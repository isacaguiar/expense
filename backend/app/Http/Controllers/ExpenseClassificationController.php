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
 *
 * `category`: uma chave grava a escolha; `"none"` grava em branco de propósito; `null` apaga a linha e volta à
 * sugerida da despesa. A resposta traz a categoria **efetiva** depois da chamada.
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

        $requested = $request->validated()['category'];

        if ($requested === null) {
            // Volta à sugerida da despesa (ou a nada, se ela não tem): apaga a linha do usuário.
            ExpenseClassification::where('user_id', $user->id)->where('expense_id', $expense->id)->delete();
            $category = SpendingCategory::isValid($expense->suggested_category) ? $expense->suggested_category : null;
        } else {
            // `none` grava a linha em branco: o usuário deixou a despesa sem categoria de propósito, e isso vence
            // a sugerida (feature 20261211-categoria-sugerida-da-despesa, plan §4, D5 e D6).
            $category = $requested === SpendingCategory::NONE ? null : $requested;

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
