<?php

namespace App\Services;

use App\Exceptions\PrepaymentRefused;
use App\Models\Expense;
use App\Models\Group;
use App\Models\GroupCycleSnapshot;
use App\Models\Quota;
use App\Models\QuotaPrepayment;
use App\Models\SettlementConfirmation;
use App\Support\BillingCycle;
use App\Support\ProofStorage;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Regras do adiantamento de parcela (feature 20261129-adiantamento-de-parcela, plan §2): o devedor paga,
 * antes de o ciclo fechar, a própria parte de uma parcela que o credor já marcou como paga; o credor
 * aceita ou recusa; quem enviou, ou o devedor, retira. Não conhece HTTP: o controller orquestra a
 * autorização, o arquivo e os avisos.
 *
 * Só o adiantamento **aceito** entra no cálculo do acerto (`CycleSummaryService`); este serviço decide os
 * estados e as elegibilidades. O estado `expired` (pendente cujo ciclo deixou de aceitar decisão) é
 * derivado aqui, sem job: veja `statusFor`.
 */
class QuotaPrepaymentService
{
    /**
     * Quem pode enviar o adiantamento de `$debtorId`: ele mesmo, ou quem paga por ele (R5 do vínculo
     * "quem paga por quem"). O controller usa o veredito para o 403 antes de qualquer outra consulta.
     */
    public function canSend(int $groupId, int $senderId, int $debtorId): bool
    {
        return $senderId === $debtorId
            || app(MemberResponsibleService::class)->canPayFor($groupId, $senderId, $debtorId);
    }

    /**
     * A parte do devedor na parcela, arredondada a 2 casas (D8): `value_quota ÷ participantes`, o mesmo
     * divisor de `CycleSummaryService::compute`.
     */
    public function amountFor(Expense $expense, Quota $quota): float
    {
        return round((float) $quota->value_quota / max($expense->payers()->count(), 1), 2);
    }

    /**
     * A parcela do ciclo `$cyclesAgo` (negativo para o futuro) que `$debtorId` pode adiantar, ou
     * `PrepaymentRefused`. Confere, nesta ordem: a parcela existe (sem materializar ocorrência Fixa), está
     * paga e não nasceu paga, o devedor participa e não é o credor, o ciclo ainda aceita adiantamento e o
     * ciclo não tem acerto confirmado (A3 do plan: o `reopen` não apaga as confirmações).
     *
     * @throws PrepaymentRefused
     */
    public function prepayableQuota(Expense $expense, int $debtorId, int $cyclesAgo): Quota
    {
        if ($expense->deleted) {
            throw new PrepaymentRefused('Esta despesa foi excluída.');
        }

        $group = $expense->group;
        $cycle = BillingCycle::cycleFor($group->closing_day, Carbon::now(), $cyclesAgo);

        $quota = $expense->quotas()
            ->whereBetween('date_expected', [$cycle['start']->toDateString(), $cycle['end']->toDateString()])
            ->orderBy('number')
            ->first();

        if ($quota === null) {
            throw new PrepaymentRefused('Não há parcela desta despesa nesta competência.');
        }

        if (! $quota->paid) {
            throw new PrepaymentRefused('A parcela ainda não foi paga pelo credor.');
        }

        if ($quota->born_paid) {
            throw new PrepaymentRefused('Esta parcela já nasceu paga: não há o que adiantar.');
        }

        if (! $expense->payers()->where('ex_users.id', $debtorId)->exists()) {
            throw new PrepaymentRefused('Só quem participa da despesa pode adiantar a parte dela.');
        }

        if ($debtorId === (int) $expense->user_payer_id) {
            throw new PrepaymentRefused('O credor da despesa não adianta a própria parte.');
        }

        $blocked = $this->cycleBlock($group, $cycle['start']);
        if ($blocked !== null) {
            throw new PrepaymentRefused($blocked);
        }

        return $quota;
    }

    /**
     * O ciclo que começa em `$cycleStart` ainda aceita envio e decisão de adiantamento? Não aceita se está
     * fechado (por data ou manualmente), selado ou já tem comprovante de acerto de qualquer par.
     */
    public function isCycleDecidable(Group $group, Carbon $cycleStart): bool
    {
        return $this->cycleBlock($group, $cycleStart) === null;
    }

    /**
     * Alguma das parcelas `$quotaIds` tem adiantamento que impede mexer no pagamento ou na despesa (R6)?
     * Trava o **aceito** (definitivo) e o **pendente de ciclo ainda decidível**; recusado, retirado e
     * pendente expirado não travam.
     *
     * @param  iterable<int>  $quotaIds
     */
    public function blocksQuotas(Group $group, iterable $quotaIds): bool
    {
        $ids = collect($quotaIds)->all();

        if ($ids === []) {
            return false;
        }

        return QuotaPrepayment::blocking()->whereIn('quota_id', $ids)->get()->contains(
            fn (QuotaPrepayment $prepayment) => $prepayment->status() === QuotaPrepayment::STATUS_ACCEPTED
                || $this->isCycleDecidable($group, $prepayment->cycle_start)
        );
    }

    /**
     * Decora as despesas de um ciclo (resposta de `summary`, `close` e `reopen`) com, de forma aditiva,
     * `prepayments` (só quando a despesa tem adiantamento) e `canPrepay: true` (só quando `$viewerId` pode
     * enviar um). **Só na resposta:** nunca entra em `compute` nem no snapshot.
     *
     * Uma consulta de adiantamentos para o ciclo inteiro (mais os dois `with` de nomes), seja qual for o
     * número de despesas. `proofUrl`, `note` e `refusalReason` saem nulos para quem não é parte (o credor, o
     * devedor e quem enviou). `canPrepay` vale com o ciclo ainda decidível, a parcela paga e não nascida
     * paga, e algum participante (nunca o credor) por quem `$viewerId` pode pagar e que ainda não tem
     * adiantamento aceito nem pendente; o credor nunca o recebe.
     *
     * @param  array<int, array<string, mixed>>  $expenses
     * @return array<int, array<string, mixed>>
     */
    public function decorate(Group $group, Carbon $cycleStart, array $expenses, int $viewerId): array
    {
        $byExpense = QuotaPrepayment::where('group_id', $group->id)
            ->where('cycle_start', $cycleStart->toDateString())
            ->with(['user:id,name', 'sentByUser:id,name'])
            ->get()
            ->groupBy('expense_id');

        $decidable = $this->isCycleDecidable($group, $cycleStart);
        $mayPayFor = null;
        $payoffTaken = null;

        return array_map(function (array $expense) use ($byExpense, $decidable, $viewerId, $group, &$mayPayFor, &$payoffTaken, $expenses) {
            $rows = $byExpense->get($expense['id'], collect());

            if ($rows->isNotEmpty()) {
                $expense['prepayments'] = $rows->map(fn (QuotaPrepayment $row) => $this->present($row, $decidable, $viewerId))->values()->all();
            }

            $creditorId = $expense['userPayerId'] ?? null;

            if (($expense['expenseType'] ?? null) === 'IN_INSTALLMENTS' && $creditorId !== $viewerId) {
                $mayPayFor ??= collect(app(MemberResponsibleService::class)->paysFor((int) $group->id, $viewerId))->pluck('id')->all();
                $payoffTaken ??= $this->payoffTaken($expenses);

                $canPayoff = collect($expense['participantDetails'] ?? [])->pluck('id')
                    ->contains(fn ($id) => $id !== $creditorId
                        && ($id === $viewerId || in_array($id, $mayPayFor, true))
                        && ! isset($payoffTaken[$expense['id'].':'.$id]));

                if ($canPayoff) {
                    $expense['canPayoff'] = true;
                }
            }

            $isCandidate = $decidable
                && ! empty($expense['paid'])
                && empty($expense['bornPaid'])
                && $creditorId !== $viewerId;

            if (! $isCandidate) {
                return $expense;
            }

            $mayPayFor ??= collect(app(MemberResponsibleService::class)->paysFor((int) $group->id, $viewerId))->pluck('id')->all();
            $taken = $rows->filter(fn (QuotaPrepayment $row) => in_array($row->status(), [QuotaPrepayment::STATUS_ACCEPTED, QuotaPrepayment::STATUS_PENDING], true))
                ->pluck('user_id')->all();

            $canPrepay = collect($expense['participantDetails'] ?? [])->pluck('id')
                ->contains(fn ($id) => $id !== $creditorId
                    && ($id === $viewerId || in_array($id, $mayPayFor, true))
                    && ! in_array($id, $taken, true));

            return $canPrepay ? $expense + ['canPrepay' => true] : $expense;
        }, $expenses);
    }

    /**
     * Quem já tem quitação aceita ou pendente nas despesas de `$expenses`, em **todos** os ciclos (o lote
     * atravessa ciclos): chaves `"<expenseId>:<userId>"`. Uma consulta só, e só se há despesa parcelada.
     *
     * @param  array<int, array<string, mixed>>  $expenses
     * @return array<string, true>
     */
    private function payoffTaken(array $expenses): array
    {
        $ids = collect($expenses)->where('expenseType', 'IN_INSTALLMENTS')->pluck('id')->all();

        if ($ids === []) {
            return [];
        }

        return QuotaPrepayment::whereIn('expense_id', $ids)
            ->whereNotNull('batch_id')
            ->whereNull('refused_at')
            ->whereNull('withdrawn_at')
            ->get(['expense_id', 'user_id'])
            ->mapWithKeys(fn (QuotaPrepayment $row) => [$row->expense_id.':'.$row->user_id => true])
            ->all();
    }

    /**
     * A linha como a resposta a mostra; só as partes leem o arquivo, a nota e o motivo da recusa.
     *
     * @return array<string, mixed>
     */
    private function present(QuotaPrepayment $row, bool $decidable, int $viewerId): array
    {
        $isParty = in_array($viewerId, [(int) $row->creditor_id, (int) $row->user_id, (int) $row->sent_by], true);
        $status = $row->status() === QuotaPrepayment::STATUS_PENDING && ! $decidable ? 'expired' : $row->status();

        return ($row->batch_id !== null ? ['batchId' => $row->batch_id] : []) + [
            'userId' => $row->user_id,
            'userName' => $row->user?->name,
            'amount' => $row->amount,
            'status' => $status,
            'sentBy' => $row->sentByUser ? ['id' => $row->sentByUser->id, 'name' => $row->sentByUser->name] : null,
            'proofUrl' => $isParty && ProofStorage::exists($row->proof_path) ? $row->proofUrl() : null,
            'note' => $isParty ? $row->note : null,
            'refusalReason' => $isParty ? $row->refusal_reason : null,
        ];
    }

    /**
     * O estado a mostrar: o de `QuotaPrepayment::status()`, mais `expired` para o pendente cujo ciclo
     * deixou de aceitar decisão (D3). O recusado e o retirado não expiram: já estão fora do cálculo.
     */
    public function statusFor(QuotaPrepayment $prepayment, Group $group): string
    {
        $status = $prepayment->status();

        if ($status === QuotaPrepayment::STATUS_PENDING && ! $this->isCycleDecidable($group, $prepayment->cycle_start)) {
            return 'expired';
        }

        return $status;
    }

    /**
     * Todas as recusas do envio, **sem gravar nada**, para o controller poder recusar antes de gravar o
     * arquivo: 403 de quem não pode enviar, 422 da parcela e do ciclo e 422 de adiantamento aceito ou
     * pendente. `submit` repete as checagens sob a trava (a corrida entre esta leitura e a gravação).
     *
     * @throws PrepaymentRefused
     */
    public function assertSendable(Expense $expense, int $debtorId, int $cyclesAgo, int $senderId): void
    {
        abort_unless($this->canSend((int) $expense->group_id, $senderId, $debtorId), 403, 'Só o devedor, ou quem paga por ele, pode adiantar esta parte.');

        $quota = $this->prepayableQuota($expense, $debtorId, $cyclesAgo);

        $this->assertCanBeSent(QuotaPrepayment::where('quota_id', $quota->id)->where('user_id', $debtorId)->first());
    }

    /**
     * Cria o adiantamento ou reaproveita a linha recusada ou retirada (R3: uma por parcela e participante).
     * O arquivo novo (`$path`) já foi gravado por quem chama, que o apaga se isto lançar; o arquivo da linha
     * anterior só é apagado **depois** de o banco apontar para o novo, e só se nenhuma outra linha o usa.
     *
     * Com a linha existente travada e relida: o aceito não se reenvia e o pendente precisa ser retirado
     * antes. Só se trava a linha que já existe (`$hadRow`): travar um par sem linha tomaria um gap lock, e
     * dois primeiros envios ao mesmo tempo se travariam um ao outro; o segundo cai no índice único.
     *
     * @return array{prepayment: QuotaPrepayment, resent: bool} `resent` é verdadeiro quando a linha anterior
     *                                                          estava recusada (o credor é avisado de novo)
     *
     * @throws PrepaymentRefused
     */
    public function submit(Expense $expense, int $debtorId, int $cyclesAgo, int $senderId, string $path, ?string $note): array
    {
        abort_unless($this->canSend((int) $expense->group_id, $senderId, $debtorId), 403, 'Só o devedor, ou quem paga por ele, pode adiantar esta parte.');

        $quota = $this->prepayableQuota($expense, $debtorId, $cyclesAgo);
        $hadRow = QuotaPrepayment::where('quota_id', $quota->id)->where('user_id', $debtorId)->exists();

        try {
            [$prepayment, $previousPath, $resent] = DB::transaction(function () use ($expense, $quota, $debtorId, $senderId, $path, $note, $hadRow) {
                // A parcela primeiro, depois o adiantamento (a ordem de `unpay` e da decisão), e `paid`
                // reconferido sob a trava: um `unpay` que acabou de passar não deixa um adiantamento numa
                // parcela desfeita (TASK-707, MÉDIO-1).
                $locked = Quota::whereKey($quota->id)->lockForUpdate()->first();
                if ($locked === null || ! $locked->paid || $locked->born_paid) {
                    throw new PrepaymentRefused('A parcela ainda não foi paga pelo credor.');
                }

                $current = $hadRow
                    ? QuotaPrepayment::where('quota_id', $quota->id)->where('user_id', $debtorId)->lockForUpdate()->first()
                    : null;

                $this->assertCanBeSent($current);

                $attributes = [
                    'group_id' => $expense->group_id,
                    'quota_id' => $quota->id,
                    'expense_id' => $expense->id,
                    // Reenviar solta a linha de uma quitação (plan §1, A2): vira adiantamento avulso.
                    'batch_id' => null,
                    'user_id' => $debtorId,
                    'creditor_id' => $expense->user_payer_id,
                    'sent_by' => $senderId,
                    'cycle_start' => BillingCycle::cycleFor($expense->group->closing_day, $quota->date_expected)['start']->toDateString(),
                    'amount' => $this->amountFor($expense, $quota),
                    'proof_path' => $path,
                    'note' => $note,
                    'sent_at' => Carbon::now(),
                    'accepted_at' => null,
                    'refused_at' => null,
                    'withdrawn_at' => null,
                    'refusal_reason' => null,
                ];

                if ($current === null) {
                    return [QuotaPrepayment::create($attributes), null, false];
                }

                $previousPath = $current->proof_path;
                $resent = $current->status() === QuotaPrepayment::STATUS_REFUSED;
                $current->forceFill($attributes)->save();

                return [$current, $previousPath, $resent];
            });
        } catch (QueryException $e) {
            // Dois primeiros envios ao mesmo tempo: o segundo bate no índice único (quota_id, user_id).
            if (! $hadRow && str_contains($e->getMessage(), 'quota_prepayments_quota_user_unique')) {
                throw new PrepaymentRefused('Já existe um adiantamento desta parte.');
            }

            throw $e;
        }

        if ($previousPath !== null && $previousPath !== $path) {
            ProofStorage::deleteIfUnreferenced($previousPath);
        }

        return ['prepayment' => $prepayment, 'resent' => $resent];
    }

    /**
     * O credor `$creditorId` aceita o adiantamento de `$debtorId`. Só de `pending`; grava `accepted_at`
     * com a linha travada e relida (dois aceites ao mesmo tempo dão um sucesso e uma recusa) e as
     * elegibilidades do ciclo conferidas de novo sob a trava.
     *
     * @throws PrepaymentRefused
     */
    public function accept(Expense $expense, int $debtorId, int $creditorId, int $cyclesAgo): QuotaPrepayment
    {
        return $this->decide($expense, $debtorId, $creditorId, $cyclesAgo, ['accepted_at' => Carbon::now()], 'Este adiantamento foi recusado: quem enviou precisa reenviar.');
    }

    /**
     * O credor recusa o adiantamento: grava `refused_at` e o motivo opcional. **Não apaga a linha nem o
     * arquivo** (D6): quem enviou reenvia ou retira.
     *
     * @throws PrepaymentRefused
     */
    public function refuse(Expense $expense, int $debtorId, int $creditorId, int $cyclesAgo, ?string $reason = null): QuotaPrepayment
    {
        return $this->decide($expense, $debtorId, $creditorId, $cyclesAgo, ['refused_at' => Carbon::now(), 'refusal_reason' => $reason], 'Este adiantamento já foi recusado.');
    }

    /**
     * Quem enviou o adiantamento, ou o devedor, o retira enquanto ele está pendente ou recusado (D7); o
     * aceito, nunca. Grava `withdrawn_at` (a linha fica, sem hard delete) e, **depois** da transação, apaga
     * o arquivo se nenhuma outra linha o usa. 403 para quem não é nenhum dos dois.
     *
     * @throws PrepaymentRefused
     */
    public function withdraw(Expense $expense, int $debtorId, int $callerId, int $cyclesAgo): QuotaPrepayment
    {
        $path = null;

        $prepayment = DB::transaction(function () use ($expense, $debtorId, $callerId, $cyclesAgo, &$path) {
            $prepayment = $this->lockedPrepayment($expense, $debtorId, $cyclesAgo, quotaMustBeEligible: false);

            abort_unless(
                $callerId === (int) $prepayment->sent_by || $callerId === (int) $prepayment->user_id,
                403,
                'Só quem enviou o adiantamento ou o devedor pode retirá-lo.'
            );

            match ($prepayment->status()) {
                QuotaPrepayment::STATUS_ACCEPTED => throw new PrepaymentRefused('Este adiantamento já foi aceito e não pode ser retirado.'),
                QuotaPrepayment::STATUS_WITHDRAWN => throw new PrepaymentRefused('Este adiantamento já foi retirado.'),
                default => null,
            };

            $this->recordDecision($prepayment, ['withdrawn_at' => Carbon::now()]);
            $path = $prepayment->proof_path;

            return $prepayment;
        });

        ProofStorage::deleteIfUnreferenced($path);

        return $prepayment;
    }

    /**
     * A parte comum de aceitar e recusar: só o credor da despesa (403 para os demais), só de `pending`.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function decide(Expense $expense, int $debtorId, int $creditorId, int $cyclesAgo, array $attributes, string $whenRefused): QuotaPrepayment
    {
        abort_unless($creditorId === (int) $expense->user_payer_id, 403, 'Só o credor desta despesa pode decidir o adiantamento.');

        return DB::transaction(function () use ($expense, $debtorId, $cyclesAgo, $attributes, $whenRefused) {
            $prepayment = $this->lockedPrepayment($expense, $debtorId, $cyclesAgo);

            match ($prepayment->status()) {
                QuotaPrepayment::STATUS_ACCEPTED => throw new PrepaymentRefused('Este adiantamento já foi aceito.'),
                QuotaPrepayment::STATUS_REFUSED => throw new PrepaymentRefused($whenRefused),
                QuotaPrepayment::STATUS_WITHDRAWN => throw new PrepaymentRefused('Este adiantamento foi retirado.'),
                default => null,
            };

            $this->recordDecision($prepayment, $attributes);

            return $prepayment;
        });
    }

    /**
     * O adiantamento do devedor na parcela do ciclo, travado (dentro da transação) e **relido**, com as
     * elegibilidades conferidas de novo sob a trava (F6 do acerto). 404 se a parcela não tem adiantamento
     * dele; 422 se o ciclo deixou de aceitar decisão.
     *
     * Trava **primeiro a parcela e depois o adiantamento**, a mesma ordem de `unpay` e de `submit`, para que
     * um `unpay` ou um envio concorrente não passe entre a leitura e a gravação (TASK-707, achado MÉDIO-1).
     * Com `$quotaMustBeEligible` falso (a retirada), só o ciclo precisa aceitar: quem enviou consegue
     * retirar o comprovante mesmo depois de o credor desfazer o pagamento da parcela (BAIXO-1).
     *
     * @throws PrepaymentRefused
     */
    private function lockedPrepayment(Expense $expense, int $debtorId, int $cyclesAgo, bool $quotaMustBeEligible = true): QuotaPrepayment
    {
        $cycle = BillingCycle::cycleFor($expense->group->closing_day, Carbon::now(), $cyclesAgo);

        $quotaIds = $expense->quotas()
            ->whereBetween('date_expected', [$cycle['start']->toDateString(), $cycle['end']->toDateString()])
            ->lockForUpdate()
            ->pluck('id');

        $prepayment = QuotaPrepayment::whereIn('quota_id', $quotaIds)
            ->where('user_id', $debtorId)
            ->lockForUpdate()
            ->first();

        abort_if($prepayment === null, 404);

        // A linha de uma quitação se decide e se retira pelo lote inteiro (plan §3, A1).
        if ($prepayment->batch_id !== null) {
            throw new PrepaymentRefused('Esta parte faz parte de uma quitação: decida a quitação inteira.');
        }

        if ($quotaMustBeEligible) {
            $this->prepayableQuota($expense, $debtorId, $cyclesAgo);
        } elseif (($blocked = $this->cycleBlock($expense->group, $cycle['start'])) !== null) {
            throw new PrepaymentRefused($blocked);
        }

        return $prepayment;
    }

    /**
     * Só se envia onde não há adiantamento, ou onde o anterior foi recusado ou retirado: o aceito é
     * definitivo e o pendente precisa ser retirado antes.
     *
     * @throws PrepaymentRefused
     */
    private function assertCanBeSent(?QuotaPrepayment $current): void
    {
        match ($current?->status()) {
            QuotaPrepayment::STATUS_ACCEPTED => throw new PrepaymentRefused('Este adiantamento já foi aceito.'),
            QuotaPrepayment::STATUS_PENDING => throw new PrepaymentRefused('Já há um adiantamento aguardando o credor: retire-o para enviar outro.'),
            default => null,
        };
    }

    /** Por que o ciclo que começa em `$cycleStart` não aceita adiantamento, ou nulo se aceita. */
    public function cycleBlock(Group $group, Carbon $cycleStart): ?string
    {
        if (BillingCycle::statusFor($group->closing_day, $cycleStart, Carbon::now()) === 'closed') {
            return 'A competência desta parcela já foi fechada.';
        }

        $snapshot = GroupCycleSnapshot::where('group_id', $group->id)
            ->where('cycle_start', $cycleStart->toDateString())
            ->first();

        if ($snapshot?->isSealed()) {
            return 'Esta competência já foi encerrada.';
        }

        if ($snapshot?->isManuallyClosedAndActive()) {
            return 'A competência desta parcela já foi fechada.';
        }

        $hasSettlementProof = SettlementConfirmation::where('group_id', $group->id)
            ->where('cycle_start', $cycleStart->toDateString())
            ->exists();

        if ($hasSettlementProof) {
            return 'O acerto desta competência já tem comprovante: não dá mais para adiantar.';
        }

        return null;
    }

    /**
     * Grava a decisão (`accepted_at`, `refused_at` ou `withdrawn_at`) por `UPDATE` do query builder, que
     * **não lista `sent_at`**, a data de **envio** (item 147: com `explicit_defaults_for_timestamp` desligado
     * uma coluna `timestamp` ganha `ON UPDATE CURRENT_TIMESTAMP`). Depois o model da memória recebe os
     * valores e fica sem atributo pendente.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function recordDecision(QuotaPrepayment $prepayment, array $attributes): void
    {
        QuotaPrepayment::whereKey($prepayment->getKey())->update($attributes);

        $prepayment->forceFill($attributes)->syncOriginal();
    }
}
