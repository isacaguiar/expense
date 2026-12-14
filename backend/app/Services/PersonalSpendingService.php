<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseClassification;
use App\Models\Group;
use App\Models\GroupCycleSnapshot;
use App\Models\PersonalExpense;
use App\Models\Quota;
use App\Models\User;
use App\Support\InstallmentSchedule;
use App\Support\SpendingCategory;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * "Meus gastos": a consolidação mensal da parte do usuário nas despesas dos grupos e nos lançamentos que
 * ele registra para si (feature 20261206-controle-de-gastos-pessoais, plan §1 e §2).
 *
 * Camadas já presentes: as ocorrências vivas do mês civil (TASK-709, `liveOccurrences`), a leitura do
 * histórico selado por cima delas (TASK-711, `occurrences`) e, juntando tudo no formato que a tela mostra,
 * os lançamentos privados e as classificações do usuário (TASK-712, `items`). Por cima de tudo, a visão que
 * a API entrega (TASK-713, `view`): filtros de origem e categoria, total e subtotais por categoria, ordem e
 * paginação.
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
    /** Itens por página quando o cliente não pede outro tamanho. */
    public const DEFAULT_PER_PAGE = 50;

    /** Teto de itens por página: o cliente não escolhe mais que isso. */
    public const MAX_PER_PAGE = 100;

    /** Rótulos do tipo, os mesmos nomes do grupo ("À Vista", "Parcelada", "Fixa"). */
    private const TYPE_LABELS = [
        'IN_CASH' => 'À Vista',
        'IN_INSTALLMENTS' => 'Parcelada',
        'FIXED' => 'Fixa',
    ];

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
        return $this->liveIn($this->groupNamesOf($user), $user, $start, $end);
    }

    /**
     * As ocorrências do intervalo como "Meus gastos" as conta: o cálculo ao vivo, **menos** o que cai dentro
     * de um ciclo selado do grupo, que vem da foto gravada nele (plan §2.1, passos 4 e 5).
     *
     * Um ciclo selado (`settled_at` preenchido) é histórico imutável: o valor que vale é o que o snapshot
     * registrou, mesmo que a despesa tenha sido editada ou excluída depois, e a fronteira que vale é a do
     * próprio snapshot (`cycle_start` e `cycle_end`), mesmo que o `closing_day` do grupo tenha mudado. Por
     * isso a versão viva de toda ocorrência cuja data cai dentro de um ciclo selado é descartada, e a do
     * snapshot a substitui. Ocorrência fora de qualquer ciclo selado continua vindo do cálculo ao vivo.
     *
     * Dois ciclos selados do mesmo grupo podem se sobrepor se o `closing_day` mudou depois de selá-los. A
     * mesma ocorrência (despesa, data e nº da parcela) entra uma vez só, pelo snapshot de início mais antigo.
     *
     * @return Collection<int, array<string, mixed>> o formato de `liveOccurrences()`, com `sealed`
     */
    public function occurrences(User $user, Carbon $start, Carbon $end): Collection
    {
        $groupNames = $this->groupNamesOf($user);

        if ($groupNames->isEmpty()) {
            return collect();
        }

        $start = $start->copy()->startOfDay();
        $end = $end->copy()->startOfDay();

        // Uma consulta para os selados que tocam o intervalo, só dos grupos de que o usuário é membro.
        $snapshots = GroupCycleSnapshot::whereIn('group_id', $groupNames->keys()->all())
            ->whereNotNull('settled_at')
            ->where('cycle_start', '<=', $end->toDateString())
            ->where('cycle_end', '>=', $start->toDateString())
            ->orderBy('cycle_start')
            ->orderBy('id')
            ->get(['id', 'group_id', 'cycle_start', 'cycle_end', 'expenses']);

        $live = $this->liveIn($groupNames, $user, $start, $end);

        if ($snapshots->isEmpty()) {
            return $live;
        }

        $sealedRanges = $snapshots->groupBy('group_id')->map(fn (Collection $rows) => $rows
            ->map(fn (GroupCycleSnapshot $snapshot) => [$snapshot->cycle_start->toDateString(), $snapshot->cycle_end->toDateString()])
            ->all());

        $kept = $live->reject(function (array $item) use ($sealedRanges) {
            foreach ($sealedRanges->get($item['group_id'], []) as [$from, $to]) {
                if ($item['date'] >= $from && $item['date'] <= $to) {
                    return true;
                }
            }

            return false;
        });

        $fromSnapshots = $this->sealedOccurrences($user, $snapshots, $groupNames, $start, $end);

        return $kept->concat($fromSnapshots)->values();
    }

    /**
     * Os itens de "Meus gastos" no intervalo, já no formato da tela: as cotas dos grupos (vivas e do
     * histórico selado) mais os lançamentos privados do usuário, cada um com a **sua** categoria.
     *
     * - Cota de grupo: `key` `s:{despesa}:{data}`, origem `group`. A categoria, nesta ordem (feature
     *   20261211-categoria-sugerida-da-despesa, plan §3): a classificação do próprio usuário na despesa (uma
     *   por despesa, vale para todas as parcelas e ocorrências dela; linha em branco = "deixei sem categoria"
     *   e vence a sugerida), depois a `suggested_category` da despesa, depois `null`, "Categoria não
     *   informada". A classificação de outro usuário nunca aparece. `suggested_category` do item é a sugerida
     *   válida da despesa (ou `null`), para a tela saber se oferece "Voltar à sugerida".
     * - Lançamento privado: `key` `p:{id}`, origem `personal`. Só os do titular, não excluídos e com a data
     *   no intervalo.
     *
     * Uma categoria gravada que deixou de ser válida (a lista é fixa em código) volta como `null`, em vez de
     * quebrar a tela. Valores em centavos inteiros. Três consultas a mais que `occurrences()`: classificações e
     * sugeridas (só quando há cota de grupo; uma de cada por mês, não por despesa) e lançamentos privados.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function items(User $user, Carbon $start, Carbon $end): Collection
    {
        $start = $start->copy()->startOfDay();
        $end = $end->copy()->startOfDay();

        $occurrences = $this->occurrences($user, $start, $end);

        $expenseIds = $occurrences->pluck('expense_id')->unique()->all();

        // `pluck` mantém a chave mesmo com valor nulo: `has()` separa "sem linha" (vale a sugerida) de "linha
        // em branco" (a pessoa deixou sem categoria de propósito e isso vence a sugerida).
        $classifications = $occurrences->isEmpty()
            ? collect()
            : ExpenseClassification::where('user_id', $user->id)
                ->whereIn('expense_id', $expenseIds)
                ->pluck('category', 'expense_id');

        // Uma consulta por mês, não por despesa. A sugerida é da despesa e vale para quem nunca escolheu.
        $suggestions = $occurrences->isEmpty()
            ? collect()
            : Expense::whereIn('id', $expenseIds)
                ->whereNotNull('suggested_category')
                ->pluck('suggested_category', 'id');

        $shared = $occurrences->map(fn (array $item) => [
            'key' => 's:'.$item['expense_id'].':'.$item['date'],
            'kind' => 'shared',
            'expense_id' => $item['expense_id'],
            'personal_id' => null,
            'description' => $item['description'],
            'date' => $item['date'],
            'amount_cents' => $item['share_cents'],
            'category' => $classifications->has($item['expense_id'])
                ? $this->validCategory($classifications->get($item['expense_id']))
                : $this->validCategory($suggestions->get($item['expense_id'])),
            'suggested_category' => $this->validCategory($suggestions->get($item['expense_id'])),
            'origin' => ['type' => 'group', 'group_id' => $item['group_id'], 'name' => $item['group_name']],
            'installment' => $item['installment'],
            'expense_type' => $this->validType($item['expense_type'] ?? null),
            'personal' => null,
        ]);

        return $shared->concat($this->personalOccurrences($user, $start, $end))->values();
    }

    /**
     * As ocorrências dos lançamentos privados do usuário no intervalo (feature
     * 20261213-meus-gastos-tipo-de-despesa, plan §3). Uma consulta só; a expansão é em PHP.
     *
     * - À Vista: uma ocorrência, em `date`.
     * - Parcelada: `InstallmentSchedule::build(amount, installments, date)` (o rateio do grupo, com o resto na
     *   última parcela); entram as parcelas cujo vencimento cai no intervalo. `amount` é o total.
     * - Fixa: uma por mês, a partir do mês de `date`, no mesmo dia (ou no último dia do mês, se ele não
     *   existir), enquanto `recurrence_ends_at` for nulo ou posterior à ocorrência (a regra de `liveIn`).
     *
     * A consulta já corta o que não pode tocar o intervalo; a Parcelada, de até
     * `InstallmentSchedule::MAX_INSTALLMENTS` parcelas, só olha para trás esse tanto de meses.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function personalOccurrences(User $user, Carbon $start, Carbon $end): Collection
    {
        $from = $start->toDateString();
        $to = $end->toDateString();

        $rows = PersonalExpense::where('user_id', $user->id)
            ->where('deleted', false)
            ->where(function ($query) use ($start, $from, $to) {
                $query->where(fn ($cash) => $cash->where('expense_type', 'IN_CASH')->whereBetween('date', [$from, $to]))
                    ->orWhere(fn ($fixed) => $fixed->where('expense_type', 'FIXED')
                        ->where('date', '<=', $to)
                        ->where(fn ($ends) => $ends->whereNull('recurrence_ends_at')->orWhere('recurrence_ends_at', '>', $from)))
                    ->orWhere(fn ($installments) => $installments->where('expense_type', 'IN_INSTALLMENTS')
                        ->where('date', '<=', $to)
                        ->where('date', '>=', $start->copy()->subMonths(InstallmentSchedule::MAX_INSTALLMENTS - 1)->toDateString()));
            })
            ->get();

        $items = collect();

        foreach ($rows as $expense) {
            foreach ($this->occurrencesOf($expense, $start, $end) as [$date, $cents, $installment]) {
                $items->push($this->personalItem($expense, $date, $cents, $installment));
            }
        }

        return $items;
    }

    /**
     * @return array<int, array{0: string, 1: int, 2: array{number: int, total: int}|null}> data, centavos, parcela
     */
    private function occurrencesOf(PersonalExpense $expense, Carbon $start, Carbon $end): array
    {
        $first = $expense->date->copy()->startOfDay();

        if ($expense->expense_type === 'IN_INSTALLMENTS') {
            $found = [];

            foreach (InstallmentSchedule::build($expense->amount, (int) $expense->installments, $first->toDateString()) as $quota) {
                if ($quota['date_expected'] >= $start->toDateString() && $quota['date_expected'] <= $end->toDateString()) {
                    $found[] = [
                        $quota['date_expected'],
                        (int) round($quota['value_quota'] * 100),
                        ['number' => $quota['number'], 'total' => (int) $expense->installments],
                    ];
                }
            }

            return $found;
        }

        $cents = (int) round(((float) $expense->amount) * 100);

        if ($expense->expense_type === 'FIXED') {
            $found = [];
            $cursor = $start->copy()->startOfMonth();

            while ($cursor->lte($end)) {
                $occurrence = $cursor->copy()->day(min($first->day, $cursor->daysInMonth))->startOfDay();

                if ($occurrence->between($start, $end)
                    && $occurrence->gte($first)
                    && ($expense->recurrence_ends_at === null || $expense->recurrence_ends_at->gt($occurrence))) {
                    $found[] = [$occurrence->toDateString(), $cents, null];
                }

                $cursor->addMonth();
            }

            return $found;
        }

        return $first->between($start, $end) ? [[$first->toDateString(), $cents, null]] : [];
    }

    /**
     * O lançamento privado no formato de item da visão (o mesmo de `items()`), para as rotas de criar e
     * editar devolverem exatamente o que a lista mostra.
     *
     * Sem argumentos, é a **primeira** ocorrência (a que o cadastro e a edição devolvem): a data gravada e, na
     * Parcelada, a parcela 1. `personal` carrega o que o diálogo precisa para editar (a data e o valor
     * gravados, não os da ocorrência) e as duas travas, calculadas com o relógio do servidor.
     *
     * @param  array{number: int, total: int}|null  $installment
     * @return array<string, mixed>
     */
    public function personalItem(PersonalExpense $expense, ?string $date = null, ?int $cents = null, ?array $installment = null): array
    {
        $type = (string) $expense->expense_type;
        $startDate = $expense->date->toDateString();

        if ($date === null) {
            $date = $startDate;
            $cents = (int) round(((float) $expense->amount) * 100);

            if ($type === 'IN_INSTALLMENTS') {
                $first = InstallmentSchedule::build($expense->amount, (int) $expense->installments, $startDate)[0];
                $cents = (int) round($first['value_quota'] * 100);
                $installment = ['number' => 1, 'total' => (int) $expense->installments];
            }
        }

        // Parcelada já iniciada: o mês atual passou do mês da 1ª parcela. Não exclui e só edita texto e categoria.
        $started = $type === 'IN_INSTALLMENTS'
            && Carbon::now()->startOfMonth()->gt($expense->date->copy()->startOfMonth());

        return [
            'key' => $type === 'IN_CASH' ? 'p:'.$expense->id : 'p:'.$expense->id.':'.$date,
            'kind' => 'personal',
            'expense_id' => null,
            'personal_id' => (int) $expense->id,
            'description' => $expense->description,
            'date' => $date,
            'amount_cents' => $cents,
            'category' => $this->validCategory($expense->category),
            'suggested_category' => null,
            'origin' => ['type' => 'personal', 'group_id' => null, 'name' => 'Pessoal'],
            'installment' => $installment,
            'expense_type' => $this->validType($type),
            'personal' => [
                'start_date' => $startDate,
                'total_amount' => round((float) $expense->amount, 2),
                'installments' => (int) $expense->installments,
                'recurrence_ends_at' => $expense->recurrence_ends_at?->toDateString(),
                'can_delete' => ! $started,
                'edit_locked' => $started,
            ],
        ];
    }

    private function validType(?string $type): ?string
    {
        return isset(self::TYPE_LABELS[$type]) ? $type : null;
    }

    /** Rótulo do tipo ("À Vista", "Parcelada", "Fixa"); `null` para tipo desconhecido (snapshot antigo). */
    public static function typeLabel(?string $type): ?string
    {
        return self::TYPE_LABELS[$type] ?? null;
    }

    /**
     * A visão mensal que a API entrega (plan §1.1, TASK-713): os itens do intervalo já filtrados, o total e
     * os subtotais por categoria, a página pedida e as origens existentes no mês.
     *
     * - `total_cents` e `by_category` cobrem **todos** os itens que passam pelos filtros, não só os da página:
     *   a soma dos subtotais é sempre igual ao total, em qualquer seleção. As somas rodam em centavos
     *   inteiros, para lista, filtros e total nunca derivarem por ponto flutuante.
     * - `$origin`: `null` (todas), `personal` ou `group:{id}`. `$category`: `null` (todas), `none` (Sem
     *   categoria) ou uma chave de `SpendingCategory`. Valor que não corresponde a nada (formato inválido,
     *   grupo alheio, categoria desconhecida) devolve a visão vazia, sem erro e sem dar pista de existência.
     * - Ordem: data decrescente, desempate pela `key`. Página fora do intervalo devolve `items` vazio, com
     *   os totais intactos. `$perPage` é limitado a 1..`MAX_PER_PAGE`.
     * - `origins` vem **antes** dos filtros (a lista do seletor não encolhe quando se filtra): Pessoal, se
     *   houver lançamento no mês, e os grupos com cota no mês, por nome.
     *
     * @return array{
     *     total_cents: int,
     *     by_category: array<int, array{category: string, total_cents: int}>,
     *     items: array<int, array<string, mixed>>,
     *     page: int,
     *     per_page: int,
     *     total_items: int,
     *     origins: array<int, array{type: string, group_id: int|null, name: string}>
     * }
     */
    public function view(User $user, Carbon $start, Carbon $end, ?string $origin = null, ?string $category = null, int $page = 1, int $perPage = self::DEFAULT_PER_PAGE): array
    {
        $all = $this->items($user, $start, $end);

        $filtered = $all
            ->filter(fn (array $item) => $this->matchesOrigin($item, $origin) && $this->matchesCategory($item, $category))
            ->sort(fn (array $a, array $b) => [$b['date'], $a['key']] <=> [$a['date'], $b['key']])
            ->values();

        $page = max($page, 1);
        $perPage = min(max($perPage, 1), self::MAX_PER_PAGE);

        return [
            'total_cents' => (int) $filtered->sum('amount_cents'),
            'by_category' => $this->byCategory($filtered),
            'items' => $filtered->slice(($page - 1) * $perPage, $perPage)->values()->all(),
            'page' => $page,
            'per_page' => $perPage,
            'total_items' => $filtered->count(),
            'origins' => $this->origins($all),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function matchesOrigin(array $item, ?string $origin): bool
    {
        if ($origin === null) {
            return true;
        }

        if ($origin === 'personal') {
            return $item['origin']['type'] === 'personal';
        }

        if (preg_match('/^group:([1-9][0-9]*)$/', $origin, $matches) === 1) {
            return $item['origin']['type'] === 'group' && $item['origin']['group_id'] === (int) $matches[1];
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function matchesCategory(array $item, ?string $category): bool
    {
        if ($category === null) {
            return true;
        }

        if ($category === SpendingCategory::NONE) {
            return $item['category'] === null;
        }

        return SpendingCategory::isValid($category) && $item['category'] === $category;
    }

    /**
     * Subtotais por categoria, na ordem da lista fixa e com "Categoria não informada" por último; categoria sem item
     * fica de fora. A soma dos `total_cents` é o `total_cents` da visão.
     *
     * @param  Collection<int, array<string, mixed>>  $items
     * @return array<int, array{category: string, total_cents: int}>
     */
    private function byCategory(Collection $items): array
    {
        $totals = [];

        foreach ($items as $item) {
            $key = $item['category'] ?? SpendingCategory::NONE;
            $totals[$key] = ($totals[$key] ?? 0) + $item['amount_cents'];
        }

        $rows = [];

        foreach ([...SpendingCategory::keys(), SpendingCategory::NONE] as $key) {
            if (isset($totals[$key])) {
                $rows[] = ['category' => $key, 'total_cents' => $totals[$key]];
            }
        }

        return $rows;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $items
     * @return array<int, array{type: string, group_id: int|null, name: string}>
     */
    private function origins(Collection $items): array
    {
        $origins = [];

        if ($items->contains(fn (array $item) => $item['origin']['type'] === 'personal')) {
            $origins[] = ['type' => 'personal', 'group_id' => null, 'name' => 'Pessoal'];
        }

        $groups = $items
            ->filter(fn (array $item) => $item['origin']['type'] === 'group')
            ->map(fn (array $item) => $item['origin'])
            ->unique('group_id')
            ->sortBy(fn (array $group) => mb_strtolower($group['name']))
            ->values()
            ->all();

        return array_merge($origins, $groups);
    }

    private function validCategory(?string $category): ?string
    {
        return SpendingCategory::isValid($category) ? $category : null;
    }

    /**
     * Só grupos vivos em que o usuário é membro: quem saiu, foi removido ou teve o grupo excluído não
     * enxerga nada dali (plan §2.1, passo 1). O nome vem junto, para a origem do item.
     *
     * @return Collection<int, string> nome por id do grupo
     */
    private function groupNamesOf(User $user): Collection
    {
        return Group::where('deleted', 0)
            ->whereHas('members', fn ($query) => $query->where('ex_users.id', $user->id))
            ->pluck('name', 'id');
    }

    /**
     * @param  Collection<int, string>  $groupNames
     * @return Collection<int, array<string, mixed>>
     */
    private function liveIn(Collection $groupNames, User $user, Carbon $start, Carbon $end): Collection
    {
        $start = $start->copy()->startOfDay();
        $end = $end->copy()->startOfDay();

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
            'sealed' => false,
        ];
    }

    /**
     * As ocorrências do usuário gravadas nos snapshots selados, dentro de `[$start, $end]`.
     *
     * @param  Collection<int, GroupCycleSnapshot>  $snapshots
     * @param  Collection<int, string>  $groupNames
     * @return Collection<int, array<string, mixed>>
     */
    private function sealedOccurrences(User $user, Collection $snapshots, Collection $groupNames, Carbon $start, Carbon $end): Collection
    {
        $memberNames = $this->legacyMemberNames($snapshots, $start, $end);
        $seen = [];
        $items = collect();

        foreach ($snapshots as $snapshot) {
            foreach ($snapshot->expenses ?? [] as $row) {
                $date = (string) ($row['date'] ?? '');

                if ($date < $start->toDateString() || $date > $end->toDateString()) {
                    continue;
                }

                $resolved = $this->shareFromSnapshotRow($row, $user, $snapshot->group_id, $memberNames);

                if ($resolved === null) {
                    continue;
                }

                $isInstallment = ($row['expenseType'] ?? null) === 'IN_INSTALLMENTS' && isset($row['installmentNumber']);
                $key = ((int) $row['id']).'|'.$date.'|'.($isInstallment ? (int) $row['installmentNumber'] : 0);

                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;

                $items->push([
                    'expense_id' => (int) $row['id'],
                    'group_id' => (int) $snapshot->group_id,
                    'group_name' => (string) $groupNames->get($snapshot->group_id),
                    'description' => (string) ($row['description'] ?? ''),
                    'date' => $date,
                    'expense_type' => (string) ($row['expenseType'] ?? ''),
                    'occurrence_value' => (float) ($row['value'] ?? 0),
                    'participants' => $resolved['participants'],
                    'share_cents' => $resolved['share_cents'],
                    'installment' => $isInstallment
                        ? ['number' => (int) $row['installmentNumber'], 'total' => (int) ($row['installmentsTotal'] ?? 0)]
                        : null,
                    'sealed' => true,
                ]);
            }
        }

        return $items;
    }

    /**
     * A cota do usuário numa linha do snapshot, ou `null` quando ele não participa **comprovadamente**.
     *
     * Snapshot novo traz `participantDetails` (ids): vale o id. Snapshot antigo só tem nomes, e então o
     * usuário só conta se o nome dele aparece uma única vez na lista da despesa **e** é único entre os
     * membros de hoje do grupo (a mesma falha-fechada de `PersonalOverviewService::participantIds`): nome
     * repetido, ou que não resolve, jamais é atribuído por suposição (plan §2.1, passo 5).
     *
     * @param  array<string, mixed>  $row
     * @param  Collection<int, Collection<int, string>>  $memberNames  nomes dos membros por grupo, só dos grupos com linha antiga
     * @return array{participants: int, share_cents: int}|null
     */
    private function shareFromSnapshotRow(array $row, User $user, int $groupId, Collection $memberNames): ?array
    {
        $details = $row['participantDetails'] ?? [];

        if (! empty($details)) {
            $ids = array_map(fn (array $participant) => (int) $participant['id'], $details);

            if (! in_array($user->id, $ids, true)) {
                return null;
            }

            $count = count($ids);
        } else {
            $names = $row['participants'] ?? [];

            if ((array_count_values($names)[$user->name] ?? 0) !== 1) {
                return null;
            }

            if (($memberNames->get($groupId) ?? collect())->filter(fn (string $name) => $name === $user->name)->count() !== 1) {
                return null;
            }

            $count = count($names);
        }

        $value = (float) ($row['value'] ?? 0);
        $share = isset($row['valuePerPerson'])
            ? (float) $row['valuePerPerson']
            : round($value / max($count, 1), 2);

        return ['participants' => $count, 'share_cents' => (int) round($share * 100)];
    }

    /**
     * Nomes dos membros de hoje, por grupo, só dos grupos que têm linha de snapshot antigo (sem
     * `participantDetails`) no intervalo. Uma consulta, e nenhuma quando todos os snapshots são novos.
     *
     * @param  Collection<int, GroupCycleSnapshot>  $snapshots
     * @return Collection<int, Collection<int, string>>
     */
    private function legacyMemberNames(Collection $snapshots, Carbon $start, Carbon $end): Collection
    {
        $groupIds = [];

        foreach ($snapshots as $snapshot) {
            foreach ($snapshot->expenses ?? [] as $row) {
                $date = (string) ($row['date'] ?? '');

                if ($date >= $start->toDateString() && $date <= $end->toDateString() && empty($row['participantDetails'])) {
                    $groupIds[$snapshot->group_id] = true;

                    break;
                }
            }
        }

        if ($groupIds === []) {
            return collect();
        }

        return Group::whereIn('id', array_keys($groupIds))
            ->with('members:ex_users.id,name')
            ->get(['id'])
            ->mapWithKeys(fn (Group $group) => [$group->id => $group->members->pluck('name')]);
    }
}
