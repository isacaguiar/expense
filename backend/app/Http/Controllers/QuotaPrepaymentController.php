<?php

namespace App\Http\Controllers;

use App\Exceptions\PrepaymentRefused;
use App\Models\Expense;
use App\Models\Group;
use App\Models\QuotaPrepayment;
use App\Services\QuotaPrepaymentService;
use App\Support\Notifier;
use App\Support\ProofStorage;
use Illuminate\Http\Request;

/**
 * Adiantamento de parcela (feature 20261129-adiantamento-de-parcela, plan §5): o devedor, ou quem paga por
 * ele, paga a parte dele numa parcela que o credor já marcou como paga, antes de o ciclo fechar. A regra
 * mora em `QuotaPrepaymentService`; aqui ficam a autorização, o corpo e o arquivo. A parcela é identificada
 * por `expense_id` + `cycles_ago` (inteiro, pode ser negativo: ciclo futuro), como `pay` e `unpay`.
 */
class QuotaPrepaymentController extends Controller
{
    /**
     * `POST /expenses/{expenseId}/prepayment` (multipart): `comprovante` (obrigatório), `descricao`
     * (até 500), `cycles_ago` e `user_id` (o devedor; sem ele, quem chama).
     *
     * Ordem das respostas: 404 para despesa inexistente, excluída ou de grupo de que o usuário não é membro;
     * 422 de validação; **403** se quem chama não é o devedor nem paga por ele, antes de qualquer consulta de
     * parcela e de gravar arquivo; 422 das regras (parcela, ciclo, estado do adiantamento), **todas antes de
     * gravar o arquivo**; só então o arquivo e a linha. Se a gravação falha, o arquivo novo é apagado.
     */
    public function store(Request $request, $expenseId)
    {
        $expense = $this->findExpenseForMember($expenseId);

        $data = $request->validate([
            'comprovante' => 'required|'.ProofStorage::UPLOAD_RULE,
            'descricao' => 'nullable|string|max:500',
            'cycles_ago' => 'nullable|integer',
            'user_id' => 'nullable|integer|exists:ex_users,id',
        ], ProofStorage::UPLOAD_MESSAGES);

        $senderId = (int) auth()->id();
        $debtorId = (int) ($data['user_id'] ?? $senderId);
        $cyclesAgo = (int) ($data['cycles_ago'] ?? 0);
        $service = app(QuotaPrepaymentService::class);

        try {
            $service->assertSendable($expense, $debtorId, $cyclesAgo, $senderId);
        } catch (PrepaymentRefused $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $path = ProofStorage::store($request->file('comprovante'), (int) $expense->group_id);

        try {
            $result = $service->submit($expense, $debtorId, $cyclesAgo, $senderId, $path, $data['descricao'] ?? null);
        } catch (PrepaymentRefused $e) {
            // A corrida: outro pedido mudou o estado entre a checagem e a trava.
            ProofStorage::delete($path);

            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            // O banco não apontou para o arquivo novo: não deixa órfão.
            ProofStorage::delete($path);

            throw $e;
        }

        // O credor decide e é avisado, menos quando foi ele mesmo quem enviou (R12). O `Notifier` é best
        // effort: uma falha dele vira log e o adiantamento, já gravado, segue 201.
        $prepayment = $result['prepayment'];
        if ((int) $prepayment->creditor_id !== $senderId) {
            Notifier::prepaymentSubmitted(
                $expense->group,
                (int) $prepayment->creditor_id,
                auth()->user()->name,
                $prepayment->user?->name,
                $prepayment->amount,
                $prepayment->cycle_start,
                (int) $prepayment->quota_id,
                (int) $prepayment->user_id,
                $result['resent']
            );
        }

        return response()->json([
            'message' => 'Adiantamento enviado. Aguarda o credor.',
            'prepayment' => [
                'userId' => $result['prepayment']->user_id,
                'amount' => $result['prepayment']->amount,
                'status' => $result['prepayment']->status(),
            ],
        ], 201);
    }

    /**
     * `DELETE /expenses/{expenseId}/prepayment?user_id=&cycles_ago=`: quem enviou o adiantamento, ou o
     * devedor, o retira enquanto está pendente ou recusado. 404 para despesa de fora, 422 de validação; no
     * service, 404 sem adiantamento, 422 de ciclo e de estado (aceito não se retira), **403** para quem não é
     * quem enviou nem o devedor. A linha fica (`withdrawn_at`); o arquivo sai do disco se ninguém mais o usa.
     */
    public function destroy(Request $request, $expenseId)
    {
        $expense = $this->findExpenseForMember($expenseId);

        $data = $request->validate([
            'user_id' => 'nullable|integer|exists:ex_users,id',
            'cycles_ago' => 'nullable|integer',
        ]);

        try {
            app(QuotaPrepaymentService::class)->withdraw(
                $expense,
                (int) ($data['user_id'] ?? auth()->id()),
                (int) auth()->id(),
                (int) ($data['cycles_ago'] ?? 0)
            );
        } catch (PrepaymentRefused $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Adiantamento retirado.']);
    }

    /**
     * `POST /expenses/{expenseId}/prepayment/accept`: o credor aceita o adiantamento de `user_id` na parcela
     * do ciclo `cycles_ago`. A parte do devedor passa a sair do acerto. Ordem: 404 (despesa de fora), 422 de
     * validação, **403** se quem chama não é o credor (no service, antes de qualquer consulta de parcela), 404
     * sem adiantamento e 422 de estado (já decidido) e de ciclo (não decidível).
     */
    public function accept(Request $request, $expenseId)
    {
        [$expense, $data] = $this->decisionTarget($request, $expenseId);

        try {
            $prepayment = app(QuotaPrepaymentService::class)->accept($expense, (int) $data['user_id'], (int) auth()->id(), (int) ($data['cycles_ago'] ?? 0));
        } catch (PrepaymentRefused $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $this->notifyDecision($expense, $prepayment, true);

        return response()->json(['message' => 'Adiantamento aceito.', 'status' => $prepayment->status()]);
    }

    /**
     * `POST /expenses/{expenseId}/prepayment/refuse`: o mesmo corpo e a mesma ordem de `accept`, mais o
     * `reason` opcional (até 500). Grava a recusa e o motivo; **não apaga a linha nem o arquivo**: quem
     * enviou reenvia (volta a pendente) ou retira.
     */
    public function refuse(Request $request, $expenseId)
    {
        [$expense, $data] = $this->decisionTarget($request, $expenseId, ['reason' => 'nullable|string|max:500']);

        try {
            $prepayment = app(QuotaPrepaymentService::class)->refuse(
                $expense,
                (int) $data['user_id'],
                (int) auth()->id(),
                (int) ($data['cycles_ago'] ?? 0),
                $data['reason'] ?? null
            );
        } catch (PrepaymentRefused $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $this->notifyDecision($expense, $prepayment, false);

        return response()->json(['message' => 'Adiantamento recusado.', 'status' => $prepayment->status()]);
    }

    /**
     * Quem enviou e o devedor sabem da decisão; o credor, que a tomou, não (R12). Se o próprio credor
     * enviou, ele também fica de fora. O motivo da recusa não vai no aviso.
     */
    private function notifyDecision(Expense $expense, QuotaPrepayment $prepayment, bool $accepted): void
    {
        $recipients = collect([$prepayment->sent_by, $prepayment->user_id])
            ->filter(fn ($id) => $id !== null && (int) $id !== (int) auth()->id())
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($recipients === []) {
            return;
        }

        Notifier::prepaymentDecided(
            $expense->group,
            $recipients,
            auth()->user()->name,
            $prepayment->user?->name,
            $prepayment->amount,
            $prepayment->cycle_start,
            $accepted
        );
    }

    /**
     * O preâmbulo de `accept` e `refuse`: despesa (404) e corpo (422). O 403 de quem não é o credor é a
     * primeira coisa que o service faz, antes de consultar parcela ou adiantamento.
     *
     * @param  array<string, mixed>  $extraRules
     * @return array{0: Expense, 1: array<string, mixed>}
     */
    private function decisionTarget(Request $request, $expenseId, array $extraRules = []): array
    {
        $expense = $this->findExpenseForMember($expenseId);

        $data = $request->validate([
            'user_id' => 'required|integer|exists:ex_users,id',
            'cycles_ago' => 'nullable|integer',
        ] + $extraRules);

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
