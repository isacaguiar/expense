<?php

namespace App\Http\Controllers;

use App\Exceptions\PrepaymentRefused;
use App\Models\Expense;
use App\Models\Group;
use App\Models\User;
use App\Services\QuotaPayoffService;
use App\Support\Notifier;
use App\Support\ProofStorage;
use Illuminate\Http\Request;

/**
 * Quitação antecipada de despesa parcelada (feature 20261222-quitacao-antecipada-despesa-parcelada, plan §4):
 * o devedor, ou quem paga por ele, paga de uma vez a parte dele nas parcelas ainda abertas. A regra mora em
 * `QuotaPayoffService`; aqui ficam a autorização, o corpo e o arquivo. O lote se identifica por
 * `expense_id` + `user_id` (atravessa ciclos, sem `cycles_ago`).
 *
 * Ordem das respostas, a do adiantamento: 404 de despesa de fora → 422 de validação → 403 antes de qualquer
 * consulta de parcela ou gravação de arquivo → 422 das regras → 404 sem lote.
 */
class QuotaPayoffController extends Controller
{
    /** `GET /expenses/{expenseId}/payoff?user_id=`: a cotação, sem gravar nada. */
    public function quote(Request $request, $expenseId)
    {
        $expense = $this->findExpenseForMember($expenseId);

        $data = $request->validate(['user_id' => 'nullable|integer|exists:ex_users,id']);

        try {
            $quote = app(QuotaPayoffService::class)->quote($expense, (int) ($data['user_id'] ?? auth()->id()), (int) auth()->id());
        } catch (PrepaymentRefused $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json($quote);
    }

    /**
     * `POST /expenses/{expenseId}/payoff` (multipart): `comprovante` (obrigatório), `descricao` (até 500) e
     * `user_id` (o devedor; sem ele, quem chama). As regras são conferidas **antes** de gravar o arquivo; se o
     * envio falha depois, o arquivo novo é apagado.
     */
    public function store(Request $request, $expenseId)
    {
        $expense = $this->findExpenseForMember($expenseId);

        $data = $request->validate([
            'comprovante' => 'required|'.ProofStorage::UPLOAD_RULE,
            'descricao' => 'nullable|string|max:500',
            'user_id' => 'nullable|integer|exists:ex_users,id',
        ], ProofStorage::UPLOAD_MESSAGES);

        $senderId = (int) auth()->id();
        $debtorId = (int) ($data['user_id'] ?? $senderId);
        $service = app(QuotaPayoffService::class);

        try {
            // 403 e 422 antes de gravar o arquivo; a cotação não grava nada.
            $service->quote($expense, $debtorId, $senderId);
        } catch (PrepaymentRefused $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $path = ProofStorage::store($request->file('comprovante'), (int) $expense->group_id);

        try {
            $result = $service->submit($expense, $debtorId, $senderId, $path, $data['descricao'] ?? null);
        } catch (PrepaymentRefused $e) {
            // A corrida: outro pedido mudou o estado entre a cotação e a trava.
            ProofStorage::delete($path);

            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            ProofStorage::delete($path);

            throw $e;
        }

        // O credor decide e é avisado, menos quando foi ele mesmo quem enviou. Best effort: uma falha do
        // `Notifier` vira log e a quitação, já gravada, segue 201.
        $creditorId = (int) $expense->user_payer_id;
        if ($creditorId !== $senderId) {
            Notifier::payoffSubmitted(
                $expense->group,
                $creditorId,
                auth()->user()->name,
                User::find($debtorId)?->name,
                $result['total'],
                $result['prepayments']->count(),
                (int) $expense->id,
                $debtorId,
                $result['resent']
            );
        }

        return response()->json([
            'message' => 'Quitação enviada. Aguarda o credor.',
            'payoff' => [
                'batchId' => $result['batchId'],
                'userId' => $debtorId,
                'total' => $result['total'],
                'count' => $result['prepayments']->count(),
                'status' => 'pending',
            ],
        ], 201);
    }

    /** `POST /expenses/{expenseId}/payoff/accept`: só o credor; um aceite decide o lote. */
    public function accept(Request $request, $expenseId)
    {
        [$expense, $data] = $this->decisionTarget($request, $expenseId);

        try {
            $result = app(QuotaPayoffService::class)->accept($expense, (int) $data['user_id'], (int) auth()->id());
        } catch (PrepaymentRefused $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $this->notifyDecision($expense, (int) $data['user_id'], $result['decided'], true);

        return response()->json(['message' => 'Quitação aceita.', 'status' => 'accepted', 'count' => $result['decided']->count(), 'expired' => $result['expired']]);
    }

    /** `POST /expenses/{expenseId}/payoff/refuse`: o mesmo corpo de `accept`, mais o `reason` opcional. */
    public function refuse(Request $request, $expenseId)
    {
        [$expense, $data] = $this->decisionTarget($request, $expenseId, ['reason' => 'nullable|string|max:500']);

        try {
            $result = app(QuotaPayoffService::class)->refuse($expense, (int) $data['user_id'], (int) auth()->id(), $data['reason'] ?? null);
        } catch (PrepaymentRefused $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $this->notifyDecision($expense, (int) $data['user_id'], $result['decided'], false);

        return response()->json(['message' => 'Quitação recusada.', 'status' => 'refused', 'count' => $result['decided']->count(), 'expired' => $result['expired']]);
    }

    /** `DELETE /expenses/{expenseId}/payoff?user_id=`: quem enviou ou o devedor retira o que não foi aceito. */
    public function destroy(Request $request, $expenseId)
    {
        $expense = $this->findExpenseForMember($expenseId);

        $data = $request->validate(['user_id' => 'nullable|integer|exists:ex_users,id']);

        try {
            $rows = app(QuotaPayoffService::class)->withdraw($expense, (int) ($data['user_id'] ?? auth()->id()), (int) auth()->id());
        } catch (PrepaymentRefused $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Quitação retirada.', 'count' => $rows->count()]);
    }

    /**
     * Quem enviou e o devedor sabem da decisão; o credor, que a tomou, não. O motivo da recusa não vai no aviso.
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\QuotaPrepayment>  $decided
     */
    private function notifyDecision(Expense $expense, int $debtorId, $decided, bool $accepted): void
    {
        $recipients = $decided->pluck('sent_by')->push($debtorId)
            ->filter(fn ($id) => $id !== null && (int) $id !== (int) auth()->id())
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($recipients === []) {
            return;
        }

        Notifier::payoffDecided(
            $expense->group,
            $recipients,
            auth()->user()->name,
            User::find($debtorId)?->name,
            round((float) $decided->sum('amount'), 2),
            $decided->count(),
            $accepted
        );
    }

    /**
     * @param  array<string, mixed>  $extraRules
     * @return array{0: Expense, 1: array<string, mixed>}
     */
    private function decisionTarget(Request $request, $expenseId, array $extraRules = []): array
    {
        $expense = $this->findExpenseForMember($expenseId);

        $data = $request->validate(['user_id' => 'required|integer|exists:ex_users,id'] + $extraRules);

        return [$expense, $data];
    }

    /** A despesa não excluída, de um grupo de que o usuário é membro (404 senão). */
    private function findExpenseForMember($expenseId): Expense
    {
        abort_unless(ctype_digit((string) $expenseId), 404);

        $expense = Expense::where('deleted', false)->findOrFail((int) $expenseId);
        $this->authorizeGroupMembership(Group::findOrFail($expense->group_id));

        return $expense;
    }
}
