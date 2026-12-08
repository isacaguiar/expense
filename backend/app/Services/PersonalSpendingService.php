<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Group;
use App\Models\Quota;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * "Meus gastos": a consolidação mensal da parte do usuário nas despesas dos grupos e nos lançamentos que
 * ele registra para si (feature 20261206-controle-de-gastos-pessoais, plan §1 e §2).
 *
 * Esta é a **primeira camada**, a das ocorrências vivas do mês civil (TASK-709): quais ocorrências de
 * despesa de grupo caem no mês e quanto cabe ao usuário em cada uma. Ciclo selado, snapshot antigo,
 * lançamentos privados, classificações, filtros e paginação entram nas tarefas seguintes.
 *
 * A seleção das ocorrências repete a regra de data de `CycleSummaryService::entries()` (À Vista pelo
 * `date_payment`, Parcelada pelo `date_expected` de cada parcela, Fixa projetada mês a mês), mas numa
 * consulta única para todos os grupos do usuário e só nas despesas em que ele participa do rateio. Não há
 * chamada por grupo: o número de queries não cresce com a quantidade de grupos (plan D1). A paridade com
 * `entries()` é travada por teste.
 *
 * Só lê. A **autorização é a consulta**: só entram grupos vivos em que o usuário é membro hoje. A linha de
 * quem saiu do grupo continua em `ex_expenses_payers`, por isso "participar da despesa" não basta.
 */
class PersonalSpendingService
{
    /**
     * As ocorrências de despesa de grupo, no intervalo `[$start, $end]`, de que o usuário participa do
     * rateio, cada uma com a cota dele. O intervalo é o mês civil quando chamado pela consulta mensal.
     *
     * A cota é `round(valor da ocorrência ÷ participantes, 2)`, a mesma conta do `valuePerPerson` do ciclo,
     * e **não** desconta adiantamento nem pagamento: a cota continua inteira depois de um Pix, de um acerto
     * ou de um adiantamento aceito. Quem apenas pagou por terceiros não está no rateio e não gera item. As
     * parcelas retroativas nascidas quitadas entram como as demais.
     *
     * @return Collection<int, array{
     *     expense_id: int,
     *     group_id: int,
     *     group_name: string,
     *     description: string,
     *     date: string,
     *     expense_type: string,
     *     occurrence_value: float,
     *     participants: int,
     *     share_cents: int,
     *     installment: array{number: int, total: int}|null
     * }>
     */
    public function liveOccurrences(User $user, Carbon $start, Carbon $end): Collection
    {
        $start = $start->copy()->startOfDay();
        $end = $end->copy()->startOfDay();

        // Só grupos vivos em que o usuário é membro: quem saiu, foi removido ou teve o grupo excluído não
        // enxerga nada dali (plan §2.1, passo 1). O nome vem junto, para a origem do item.
        $groupNames = Group::where('deleted', 0)
            ->whereHas('members', fn ($query) => $query->where('ex_users.id', $user->id))
            ->pluck('name', 'id');

        if ($groupNames->isEmpty()) {
            return collect();
        }

        $groupIds = $groupNames->keys()->all();
        $occurrences = collect();

        // À Vista e Fixa (primeira ocorrência): `date_payment` dentro do intervalo. A parcela do intervalo, se
        // existir, dá o valor; senão vale o `total_value`.
        $direct = $this->participating($user, $groupIds)
            ->where('expense_type', '!=', 'IN_INSTALLMENTS')
            ->whereBetween('date_payment', [$start->toDateString(), $end->toDateString()])
            ->where(function ($query) use ($start) {
                $query->where('expense_type', '!=', 'FIXED')
                    ->orWhereNull('fixed_recurrence_ends_at')
                    ->orWhere('fixed_recurrence_ends_at', '>', $start->copy()->startOfMonth());
            })
            ->with(['quotas' => fn ($query) => $this->quotasIn($query, $start, $end)])
            ->get();

        foreach ($direct as $expense) {
            $quota = $expense->quotas->first(fn (Quota $quota) => $quota->date_expected->between($start, $end));

            $occurrences->push($this->occurrence(
                $expense,
                $groupNames,
                $expense->date_payment->copy(),
                (float) ($quota->value_quota ?? $expense->total_value),
                null,
            ));
        }

        // Parcelada: cada parcela cujo vencimento cai no intervalo, inclusive a retroativa nascida quitada.
        $installmentQuotas = Quota::whereBetween('date_expected', [$start->toDateString(), $end->toDateString()])
            ->whereHas('expense', fn ($query) => $this->participatingConstraint($query, $user, $groupIds)
                ->where('expense_type', 'IN_INSTALLMENTS'))
            ->with(['expense' => fn ($query) => $query->withCount('payers')])
            ->get();

        foreach ($installmentQuotas as $quota) {
            $occurrences->push($this->occurrence(
                $quota->expense,
                $groupNames,
                $quota->date_expected->copy(),
                (float) $quota->value_quota,
                ['number' => (int) $quota->number, 'total' => (int) $quota->expense->installments],
            ));
        }

        // Fixa já iniciada antes do intervalo: uma ocorrência por mês, no dia do `date_payment` (ou no último
        // dia do mês, se ele não existir), enquanto a recorrência estiver ativa. A parcela congelada da
        // ocorrência, se existir, dá o valor; senão a projeção usa o `total_value` atual.
        $fixedCandidates = $this->participating($user, $groupIds)
            ->where('expense_type', 'FIXED')
            ->where('date_payment', '<', $start->toDateString())
            ->where(function ($query) use ($start) {
                $query->whereNull('fixed_recurrence_ends_at')
                    ->orWhere('fixed_recurrence_ends_at', '>', $start);
            })
            ->with(['quotas' => fn ($query) => $this->quotasIn($query, $start, $end)])
            ->get();

        foreach ($fixedCandidates as $expense) {
            $cursor = $start->copy()->startOfMonth();

            while ($cursor->lte($end)) {
                $day = min($expense->date_payment->day, $cursor->daysInMonth);
                $occurrenceDate = $cursor->copy()->day($day)->startOfDay();

                $recurrenceActive = is_null($expense->fixed_recurrence_ends_at)
                    || $expense->fixed_recurrence_ends_at->gt($occurrenceDate);

                if ($occurrenceDate->between($start, $end) && $recurrenceActive) {
                    $quota = $expense->quotas->first(fn (Quota $quota) => $quota->date_expected->isSameDay($occurrenceDate));

                    $occurrences->push($this->occurrence(
                        $expense,
                        $groupNames,
                        $occurrenceDate,
                        (float) ($quota->value_quota ?? $expense->total_value),
                        null,
                    ));
                }

                $cursor->addMonth();
            }
        }

        return $occurrences->values();
    }

    /**
     * Despesas vivas, dos grupos dados, em que o usuário participa do rateio, com a contagem de
     * participantes (o divisor da cota).
     */
    private function participating(User $user, array $groupIds)
    {
        return $this->participatingConstraint(Expense::query(), $user, $groupIds)->withCount('payers');
    }

    private function participatingConstraint($query, User $user, array $groupIds)
    {
        return $query->whereIn('group_id', $groupIds)
            ->where('deleted', false)
            ->whereHas('payers', fn ($payers) => $payers->where('ex_users.id', $user->id));
    }

    private function quotasIn($query, Carbon $start, Carbon $end): void
    {
        $query->whereBetween('date_expected', [$start->toDateString(), $end->toDateString()]);
    }

    /**
     * @param  Collection<int, string>  $groupNames
     * @param  array{number: int, total: int}|null  $installment
     * @return array<string, mixed>
     */
    private function occurrence(Expense $expense, Collection $groupNames, Carbon $date, float $value, ?array $installment): array
    {
        // `payers_count` vem do `withCount`; o usuário participa, então nunca é zero, mas o `max` protege a conta.
        $participants = max((int) ($expense->payers_count ?? 1), 1);

        return [
            'expense_id' => (int) $expense->id,
            'group_id' => (int) $expense->group_id,
            'group_name' => (string) $groupNames->get($expense->group_id),
            'description' => (string) $expense->description,
            'date' => $date->toDateString(),
            'expense_type' => (string) $expense->expense_type,
            'occurrence_value' => $value,
            'participants' => $participants,
            // A mesma conta do `valuePerPerson` do ciclo, em centavos inteiros para as somas não derivarem.
            'share_cents' => (int) round(round($value / $participants, 2) * 100),
            'installment' => $installment,
        ];
    }
}
