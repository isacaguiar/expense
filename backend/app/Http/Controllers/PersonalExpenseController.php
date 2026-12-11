<?php

namespace App\Http\Controllers;

use App\Http\Requests\PersonalExpenseRequest;
use App\Models\PersonalExpense;
use App\Services\PersonalSpendingService;
use Illuminate\Http\JsonResponse;

/**
 * Lançamentos privados de "Meus gastos": criar, editar e excluir (logicamente) um gasto do próprio usuário,
 * sem grupo, credor nem acerto (feature 20261206-controle-de-gastos-pessoais, plan §3.2, TASK-715).
 *
 * Toda consulta filtra por `user_id` do token: não há id de usuário na rota nem no corpo. Lançamento de outra
 * conta, excluído ou inexistente responde o mesmo 404, para não confirmar a existência do alheio. Nada é
 * escrito em log (valor e descrição são dado financeiro privado).
 */
class PersonalExpenseController extends Controller
{
    public function __construct(private readonly PersonalSpendingService $spending) {}

    public function store(PersonalExpenseRequest $request): JsonResponse
    {
        $user = auth('api')->user();
        abort_unless($user, 401);

        $expense = PersonalExpense::create([
            ...$this->fields($request),
            'user_id' => $user->id,
            'deleted' => false,
        ]);

        return response()->json($this->present($expense), 201);
    }

    public function update(PersonalExpenseRequest $request, int $id): JsonResponse
    {
        $expense = $this->owned($id);
        $expense->update($this->fields($request));

        return response()->json($this->present($expense->refresh()));
    }

    public function destroy(int $id): JsonResponse
    {
        $expense = $this->owned($id);
        $expense->update(['deleted' => true]);

        return response()->json(['message' => 'Lançamento excluído.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function fields(PersonalExpenseRequest $request): array
    {
        $data = $request->validated();

        return [
            'description' => trim($data['description']),
            'date' => $data['date'],
            'amount' => $data['amount'],
            'category' => $data['category'] ?? null,
        ];
    }

    private function owned(int $id): PersonalExpense
    {
        $user = auth('api')->user();
        abort_unless($user, 401);

        $expense = PersonalExpense::where('user_id', $user->id)->where('deleted', false)->find($id);
        abort_unless($expense, 404, 'Lançamento não encontrado.');

        return $expense;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(PersonalExpense $expense): array
    {
        return SpendingController::present($this->spending->personalItem($expense));
    }
}
