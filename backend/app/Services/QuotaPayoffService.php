<?php

namespace App\Services;

use App\Exceptions\PrepaymentRefused;
use App\Models\Expense;
use App\Models\Quota;
use App\Models\QuotaPrepayment;
use App\Support\BillingCycle;
use Carbon\Carbon;
use Illuminate\Support\Collection;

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
