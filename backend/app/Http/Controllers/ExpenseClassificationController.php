<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExpenseClassificationRequest;
use App\Models\Expense;
use App\Models\ExpenseClassification;
use App\Support\SpendingCategory;
use Illuminate\Http\JsonResponse;

/**
 * `PUT /api/me/spending/classifications/{expenseId}`: a categoria que o usuário dá a uma despesa de grupo em
 * "Meus gastos" (feature 20261206-controle-de-gastos-pessoais, plan §3.2 e D5, TASK-716).
 *
 * A classificação é privada e por usuário: grava só em `ex_expense_classifications`, sem tocar na despesa,
 * no rateio nem na linha do grupo. Vale para todas as parcelas e ocorrências da despesa. Só classifica quem
 * é membro vivo de um grupo vivo e participante do rateio da despesa; despesa de outro grupo, em que o
 * usuário não participa, excluída ou inexistente responde o mesmo 404, para não confirmar a existência do
 * alheio. Nada é escrito em log.
 */
class ExpenseClassificationController extends Controller
{
    public function update(ExpenseClassificationRequest $request, int $expenseId): JsonResponse
    {
        $user = auth('api')->user();
        abort_unless($user, 401);

        $expense = Expense::where('deleted', false)
            ->whereHas('group', fn ($group) => $group->where('deleted', 0)
                ->whereHas('members', fn ($members) => $members->where('ex_users.id', $user->id)))
            ->whereHas('payers', fn ($payers) => $payers->where('ex_users.id', $user->id))
            ->find($expenseId);
        abort_unless($expense, 404, 'Despesa não encontrada.');

        $category = $request->validated()['category'];

        if ($category === null) {
            ExpenseClassification::where('user_id', $user->id)->where('expense_id', $expense->id)->delete();
        } else {
            ExpenseClassification::updateOrCreate(
                ['user_id' => $user->id, 'expense_id' => $expense->id],
                ['category' => $category],
            );
        }

        return response()->json([
            'expense_id' => (int) $expense->id,
            'category' => $category,
            'category_label' => SpendingCategory::label($category),
        ]);
    }
}
