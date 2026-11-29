<?php

namespace App\Http\Controllers;

use App\Exceptions\PrepaymentRefused;
use App\Models\Expense;
use App\Models\Group;
use App\Services\QuotaPrepaymentService;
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

    /** A despesa não excluída, de um grupo de que o usuário é membro (404 senão). */
    private function findExpenseForMember($expenseId): Expense
    {
        abort_unless(ctype_digit((string) $expenseId), 404);

        $expense = Expense::where('deleted', false)->findOrFail((int) $expenseId);
        $this->authorizeGroupMembership(Group::findOrFail($expense->group_id));

        return $expense;
    }
}
