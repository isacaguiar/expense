<?php

namespace App\Services;

use App\Exceptions\PrepaymentRefused;
use App\Models\Expense;
use App\Models\Quota;
use App\Models\QuotaPrepayment;
use App\Support\BillingCycle;
use App\Support\ProofStorage;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Quitação antecipada de despesa parcelada (feature 20261222-quitacao-antecipada-despesa-parcelada, plan §2):
 * o devedor paga de uma vez a parte dele nas parcelas ainda abertas, da do ciclo vigente em diante. Cada
 * parcela vira uma linha do adiantamento da 075, todas com o mesmo `batch_id`. Não conhece HTTP.
 *
 * Esta classe decide **quais parcelas entram** e **quanto vale o total**; a mesma lista alimenta a cotação
 * mostrada antes do envio e o envio.
 */
class QuotaPayoffService
{
    public const EXCLUDED_ALREADY_PREPAID = 'already_prepaid';

    public const EXCLUDED_CLOSED = 'closed';

    public function __construct(private readonly QuotaPrepaymentService $prepayments) {}

    /**
     * As parcelas que entram na quitação de `$debtorId`, por `number`, ou `PrepaymentRefused`.
     *
     * @return Collection<int, Quota>
     *
     * @throws PrepaymentRefused
     */
    public function payableQuotas(Expense $expense, int $debtorId): Collection
    {
        return $this->evaluate($expense, $debtorId)['included'];
    }

    /**
     * A cotação, sem gravar nada (R6): total, parcelas que entram e as que ficam de fora com o motivo.
     * 403 antes de qualquer consulta de parcela para quem não pode enviar por `$debtorId`.
     *
     * @return array{total: float, count: int, quotas: list<array<string, mixed>>, excluded: list<array<string, mixed>>}
     *
     * @throws PrepaymentRefused
     */
    public function quote(Expense $expense, int $debtorId, int $senderId): array
    {
        abort_unless($this->prepayments->canSend((int) $expense->group_id, $senderId, $debtorId), 403, 'Só o devedor, ou quem paga por ele, pode quitar esta parte.');

        ['included' => $included, 'excluded' => $excluded] = $this->evaluate($expense, $debtorId);
        $closingDay = $expense->group->closing_day;

        $quotas = $included->map(fn (Quota $quota) => [
            'number' => (int) $quota->number,
            'dateExpected' => $quota->date_expected->toDateString(),
            'cycleStart' => BillingCycle::cycleFor($closingDay, $quota->date_expected)['start']->toDateString(),
            'amount' => $this->prepayments->amountFor($expense, $quota),
            'paid' => (bool) $quota->paid,
        ])->values();

        return [
            // A soma das partes já arredondadas por parcela, nunca `total ÷ n` (R2): bate com o que o acerto desconta.
            'total' => round((float) $quotas->sum('amount'), 2),
            'count' => $quotas->count(),
            'quotas' => $quotas->all(),
            'excluded' => $excluded,
        ];
    }

    /**
     * Envia a quitação: uma linha de adiantamento por parcela que entra, todas com o **mesmo** `batch_id`,
     * `proof_path`, `note`, `sent_by` e `sent_at` (R4). Atômico (D3): ou grava todas ou nenhuma. Reaproveita a
     * linha recusada ou retirada de uma parcela (a 075 R3: uma por parcela e participante).
     *
     * O arquivo novo (`$path`) já foi gravado por quem chama, que o apaga se isto lançar; os arquivos das
     * linhas reaproveitadas só saem **depois** do commit, e só se nenhuma outra linha os usa. As parcelas
     * são travadas primeiro e depois as linhas, a ordem de `unpay` e da 075; a lista é relida sob a trava.
     *
     * @return array{batchId: string, prepayments: Collection<int, QuotaPrepayment>, total: float, resent: bool} `resent` é
     *                                                                                                           verdadeiro quando alguma linha reaproveitada estava recusada (o credor é avisado de novo)
     *
     * @throws PrepaymentRefused
     */
    public function submit(Expense $expense, int $debtorId, int $senderId, string $path, ?string $note): array
    {
        abort_unless($this->prepayments->canSend((int) $expense->group_id, $senderId, $debtorId), 403, 'Só o devedor, ou quem paga por ele, pode quitar esta parte.');

        $batchId = (string) Str::uuid();

        try {
            [$rows, $previousPaths, $resent] = DB::transaction(function () use ($expense, $debtorId, $senderId, $path, $note, $batchId) {
                $currentStart = BillingCycle::cycleFor($expense->group->closing_day, Carbon::now())['start'];

                $expense->quotas()
                    ->where('date_expected', '>=', $currentStart->toDateString())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $quotas = $this->payableQuotas($expense, $debtorId);

                $existing = QuotaPrepayment::where('user_id', $debtorId)
                    ->whereIn('quota_id', $quotas->pluck('id'))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('quota_id');

                $rows = collect();
                $previousPaths = [];
                $resent = false;
                $now = Carbon::now();

                foreach ($quotas as $quota) {
                    $current = $existing->get($quota->id);

                    $attributes = [
                        'group_id' => $expense->group_id,
                        'quota_id' => $quota->id,
                        'expense_id' => $expense->id,
                        'batch_id' => $batchId,
                        'user_id' => $debtorId,
                        'creditor_id' => $expense->user_payer_id,
                        'sent_by' => $senderId,
                        'cycle_start' => BillingCycle::cycleFor($expense->group->closing_day, $quota->date_expected)['start']->toDateString(),
                        'amount' => $this->prepayments->amountFor($expense, $quota),
                        'proof_path' => $path,
                        'note' => $note,
                        'sent_at' => $now,
                        'accepted_at' => null,
                        'refused_at' => null,
                        'withdrawn_at' => null,
                        'refusal_reason' => null,
                    ];

                    if ($current === null) {
                        $rows->push(QuotaPrepayment::create($attributes));

                        continue;
                    }

                    $previousPaths[] = $current->proof_path;
                    $resent = $resent || $current->status() === QuotaPrepayment::STATUS_REFUSED;
                    $current->forceFill($attributes)->save();
                    $rows->push($current);
                }

                return [$rows, $previousPaths, $resent];
            });
        } catch (QueryException $e) {
            // Dois primeiros envios ao mesmo tempo: o segundo bate no índice único (quota_id, user_id).
            if (str_contains($e->getMessage(), 'quota_prepayments_quota_user_unique')) {
                throw new PrepaymentRefused('Já existe um adiantamento desta parte.');
            }

            throw $e;
        }

        foreach (array_unique(array_filter($previousPaths)) as $previous) {
            if ($previous !== $path) {
                ProofStorage::deleteIfUnreferenced($previous);
            }
        }

        return [
            'batchId' => $batchId,
            'prepayments' => $rows,
            'total' => round((float) $rows->sum('amount'), 2),
            'resent' => $resent,
        ];
    }

    /**
     * O credor aceita a quitação do devedor: **um** aceite decide o lote (D5). Grava `accepted_at` nas linhas
     * pendentes cujo ciclo ainda aceita decisão (D6-B); as de ciclo que já fechou ficam como estão e viram
     * `expired` na leitura. `compute` passa a descontar cada parcela aceita.
     *
     * @return array{decided: Collection<int, QuotaPrepayment>, expired: int}
     *
     * @throws PrepaymentRefused
     */
    public function accept(Expense $expense, int $debtorId, int $creditorId): array
    {
        return $this->decide($expense, $debtorId, $creditorId, ['accepted_at' => Carbon::now()]);
    }

    /**
     * O credor recusa a quitação: grava `refused_at` e o motivo opcional nas linhas decididas (mesmas regras de
     * `accept`). As parcelas voltam a ser devidas e quem enviou pode reenviar (D4-A).
     *
     * @return array{decided: Collection<int, QuotaPrepayment>, expired: int}
     *
     * @throws PrepaymentRefused
     */
    public function refuse(Expense $expense, int $debtorId, int $creditorId, ?string $reason = null): array
    {
        return $this->decide($expense, $debtorId, $creditorId, ['refused_at' => Carbon::now(), 'refusal_reason' => $reason]);
    }

    /**
     * Quem enviou a quitação, ou o devedor, a retira (R4): grava `withdrawn_at` em todas as linhas do lote que
     * **não estão aceitas** (pendentes, recusadas e expiradas); a aceita nunca. O arquivo só sai **depois** do
     * commit e só se nenhuma linha viva o usa. 403 para quem não é nenhum dos dois; sem lote 404; sem linha
     * retirável (já aceita ou já retirada) 422.
     *
     * @return Collection<int, QuotaPrepayment> as linhas retiradas
     *
     * @throws PrepaymentRefused
     */
    public function withdraw(Expense $expense, int $debtorId, int $callerId): Collection
    {
        $paths = [];

        $withdrawn = DB::transaction(function () use ($expense, $debtorId, $callerId, &$paths) {
            $expense->quotas()->orderBy('id')->lockForUpdate()->pluck('id');

            $rows = $this->latestBatchRows($expense, $debtorId);

            abort_if($rows->isEmpty(), 404);

            abort_unless(
                $callerId === $debtorId || $rows->contains(fn (QuotaPrepayment $row) => (int) $row->sent_by === $callerId),
                403,
                'Só quem enviou a quitação ou o devedor pode retirá-la.'
            );

            $retirable = $rows->filter(fn (QuotaPrepayment $row) => ! in_array($row->status(), [QuotaPrepayment::STATUS_ACCEPTED, QuotaPrepayment::STATUS_WITHDRAWN], true))->values();

            if ($retirable->isEmpty()) {
                throw new PrepaymentRefused('Esta quitação já foi aceita ou já foi retirada.');
            }

            $attributes = ['withdrawn_at' => Carbon::now()];
            QuotaPrepayment::whereIn('id', $retirable->pluck('id'))->update($attributes);
            $retirable->each(fn (QuotaPrepayment $row) => $row->forceFill($attributes)->syncOriginal());
            $paths = $retirable->pluck('proof_path')->unique()->all();

            return $retirable;
        });

        foreach ($paths as $path) {
            ProofStorage::deleteIfUnreferenced($path);
        }

        return $withdrawn;
    }

    /**
     * As linhas, travadas, do **lote mais recente** do devedor na despesa (o de maior `sent_at`, desempate por
     * `id`). Decidir, retirar e autorizar agem sobre um lote só: as linhas de um lote antigo que sobraram em
     * parcelas que já não entram (ciclo fechado) não dão a quem as enviou poder sobre o lote novo (TASK-982,
     * MÉDIO-1 da revisão de segurança). Chamar dentro da transação, depois de travar as parcelas.
     *
     * @return Collection<int, QuotaPrepayment>
     */
    private function latestBatchRows(Expense $expense, int $debtorId): Collection
    {
        $all = QuotaPrepayment::where('expense_id', $expense->id)
            ->where('user_id', $debtorId)
            ->whereNotNull('batch_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($all->isEmpty()) {
            return $all;
        }

        $latest = $all->sortBy([['sent_at', 'asc'], ['id', 'asc']])->last()->batch_id;

        return $all->where('batch_id', $latest)->values();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{decided: Collection<int, QuotaPrepayment>, expired: int}
     */
    private function decide(Expense $expense, int $debtorId, int $creditorId, array $attributes): array
    {
        abort_unless($creditorId === (int) $expense->user_payer_id, 403, 'Só o credor desta despesa pode decidir a quitação.');

        return DB::transaction(function () use ($expense, $debtorId, $attributes) {
            if ($expense->deleted) {
                throw new PrepaymentRefused('Esta despesa foi excluída.');
            }

            // A parcela primeiro, depois as linhas: a ordem de `submit`, de `unpay` e da 075.
            $expense->quotas()->orderBy('id')->lockForUpdate()->pluck('id');

            $rows = $this->latestBatchRows($expense, $debtorId);

            abort_if($rows->isEmpty(), 404);

            $pending = $rows->filter(fn (QuotaPrepayment $row) => $row->status() === QuotaPrepayment::STATUS_PENDING);

            if ($pending->isEmpty()) {
                throw new PrepaymentRefused('Esta quitação já foi decidida ou retirada.');
            }

            $decidable = $pending->filter(fn (QuotaPrepayment $row) => $this->prepayments->isCycleDecidable($expense->group, $row->cycle_start))->values();

            if ($decidable->isEmpty()) {
                throw new PrepaymentRefused('As competências desta quitação já foram fechadas: não dá mais para decidir.');
            }

            QuotaPrepayment::whereIn('id', $decidable->pluck('id'))->update($attributes);
            $decidable->each(fn (QuotaPrepayment $row) => $row->forceFill($attributes)->syncOriginal());

            return ['decided' => $decidable, 'expired' => $pending->count() - $decidable->count()];
        });
    }

    /**
     * @return array{included: Collection<int, Quota>, excluded: list<array{number: int, reason: string}>}
     *
     * @throws PrepaymentRefused
     */
    private function evaluate(Expense $expense, int $debtorId): array
    {
        if ($expense->deleted) {
            throw new PrepaymentRefused('Esta despesa foi excluída.');
        }

        if ($expense->expense_type !== 'IN_INSTALLMENTS') {
            throw new PrepaymentRefused('Só uma despesa parcelada pode ser quitada.');
        }

        if (! $expense->payers()->where('ex_users.id', $debtorId)->exists()) {
            throw new PrepaymentRefused('Só quem participa da despesa pode quitar a parte dela.');
        }

        if ($debtorId === (int) $expense->user_payer_id) {
            throw new PrepaymentRefused('O credor da despesa não quita a própria parte.');
        }

        $group = $expense->group;
        $currentStart = BillingCycle::cycleFor($group->closing_day, Carbon::now())['start'];

        $candidates = $expense->quotas()
            ->where('date_expected', '>=', $currentStart->toDateString())
            ->where('born_paid', false)
            ->orderBy('number')
            ->get();

        $rows = QuotaPrepayment::where('user_id', $debtorId)
            ->whereIn('quota_id', $candidates->pluck('id'))
            ->get()
            ->keyBy('quota_id');

        $included = collect();
        $excluded = [];

        foreach ($candidates as $quota) {
            $status = $rows->get($quota->id)?->status();

            // Já pago individualmente (R3, D7-A): aceito ou aguardando. Recusado e retirado reentram.
            if (in_array($status, [QuotaPrepayment::STATUS_ACCEPTED, QuotaPrepayment::STATUS_PENDING], true)) {
                $excluded[] = ['number' => (int) $quota->number, 'reason' => self::EXCLUDED_ALREADY_PREPAID];

                continue;
            }

            $cycleStart = BillingCycle::cycleFor($group->closing_day, $quota->date_expected)['start'];

            if ($this->prepayments->cycleBlock($group, $cycleStart) !== null) {
                $excluded[] = ['number' => (int) $quota->number, 'reason' => self::EXCLUDED_CLOSED];

                continue;
            }

            $included->push($quota);
        }

        if ($included->isEmpty()) {
            throw new PrepaymentRefused('Não há parcela em aberto para quitar.');
        }

        return ['included' => $included, 'excluded' => $excluded];
    }
}
