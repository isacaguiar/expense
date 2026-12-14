<?php

namespace App\Http\Controllers;

use App\Http\Requests\PersonalExpenseRequest;
use App\Models\PersonalExpense;
use App\Services\PersonalSpendingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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
            ...$this->typeFields($request),
            'user_id' => $user->id,
            'deleted' => false,
        ]);

        return response()->json($this->present($expense), 201);
    }

    public function update(PersonalExpenseRequest $request, int $id): JsonResponse
    {
        $expense = $this->owned($id);
        $this->guardEdit($expense, $request);
        $expense->update($this->fields($request));

        return response()->json($this->present($expense->refresh()));
    }

    /**
     * Exclui conforme o tipo, no mês que está na tela (feature 20261213-meus-gastos-tipo-de-despesa, plan §4):
     *
     * - À Vista: exclusão lógica.
     * - Fixa: encerra a partir de `month` (`recurrence_ends_at` = dia 1º dele; os meses anteriores continuam).
     *   `month` é obrigatório e fica entre o mês de início e o mês atual, antes de um encerramento já gravado.
     *   No mês de início equivale a excluir tudo.
     * - Parcelada: só enquanto o mês atual ainda é o da 1ª parcela; depois disso, 422 e nada muda.
     *
     * `month` (`AAAA-MM`) vem na query; o resto do contrato (404 igual para alheio, nada em log) é o de sempre.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']], [
            'month.date_format' => 'Informe o mês no formato AAAA-MM.',
        ]);

        $expense = $this->owned($id);

        if ($expense->expense_type === 'IN_INSTALLMENTS') {
            if (Carbon::now()->startOfMonth()->gt($expense->date->copy()->startOfMonth())) {
                $this->refuse('expense_type', 'Esta despesa parcelada já começou e não pode ser excluída.');
            }
        }

        if ($expense->expense_type === 'FIXED') {
            return $this->stopFixed($expense, $data['month'] ?? null);
        }

        $expense->update(['deleted' => true]);

        return response()->json(['message' => 'Lançamento excluído.']);
    }

    private function stopFixed(PersonalExpense $expense, ?string $month): JsonResponse
    {
        if ($month === null) {
            $this->refuse('month', 'Informe o mês a partir do qual a despesa fixa deixa de valer.');
        }

        $cutoff = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $startMonth = $expense->date->copy()->startOfMonth();

        if ($cutoff->lt($startMonth) || $cutoff->gt(Carbon::now()->startOfMonth())) {
            $this->refuse('month', 'Esse mês está fora do período desta despesa fixa.');
        }

        if ($expense->recurrence_ends_at !== null && $cutoff->gte($expense->recurrence_ends_at)) {
            $this->refuse('month', 'Esta despesa fixa já está encerrada nesse mês.');
        }

        if ($cutoff->eq($startMonth)) {
            $expense->update(['deleted' => true]);

            return response()->json(['message' => 'Lançamento excluído.']);
        }

        $expense->update(['recurrence_ends_at' => $cutoff->toDateString()]);

        return response()->json(['message' => 'Despesa fixa encerrada a partir de '.$cutoff->format('m/Y').'.']);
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

    /**
     * O que a edição não pode mudar (feature 20261213-meus-gastos-tipo-de-despesa, plan §2 e specify §2.4):
     * o tipo e o nº de parcelas nunca; numa Parcelada já iniciada (o mês atual passou do mês da 1ª parcela)
     * também o valor e a data, só descrição e categoria. O cliente reenvia o valor e a data gravados, então
     * salvar só a descrição passa. Tipo ausente vale "o mesmo" (cliente antigo); numa Parcelada o nº de parcelas gravado é exigido no corpo. Valor comparado em centavos.
     */
    private function guardEdit(PersonalExpense $expense, PersonalExpenseRequest $request): void
    {
        $data = $request->validated();
        $type = $data['expense_type'] ?? $expense->expense_type;

        if ($type !== $expense->expense_type) {
            $this->refuse('expense_type', 'O tipo da despesa não pode ser alterado.');
        }

        // Numa Parcelada o cliente reenvia o nº de parcelas gravado; omitido, ou diferente, é recusado. Sem isso
        // um corpo sem `expense_type` escaparia das regras de `installments`, que dependem do tipo enviado.
        if ($expense->expense_type === 'IN_INSTALLMENTS'
            && (! is_numeric($data['installments'] ?? null) || (int) $data['installments'] !== (int) $expense->installments)) {
            $this->refuse('installments', 'O número de parcelas não pode ser alterado.');
        }

        $started = $expense->expense_type === 'IN_INSTALLMENTS'
            && Carbon::now()->startOfMonth()->gt($expense->date->copy()->startOfMonth());

        if ($started && (
            $data['date'] !== $expense->date->toDateString()
            || (int) round(((float) $data['amount']) * 100) !== (int) round(((float) $expense->amount) * 100)
        )) {
            $this->refuse('amount', 'Esta despesa parcelada já começou: só a descrição e a categoria podem ser alteradas.');
        }

        // Fixa já encerrada: uma data de início no mês do encerramento ou depois a faria sumir de todos os meses.
        if ($expense->expense_type === 'FIXED' && $expense->recurrence_ends_at !== null
            && Carbon::parse($data['date'])->gte($expense->recurrence_ends_at)) {
            $this->refuse('date', 'Esta despesa fixa já foi encerrada: a data de início precisa ser anterior ao encerramento.');
        }
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }

    /**
     * Tipo e nº de parcelas, só no cadastro: depois de criado o lançamento não muda de tipo (plan §2). O tipo
     * ausente vale À Vista; `installments` só conta na Parcelada.
     *
     * @return array<string, mixed>
     */
    private function typeFields(PersonalExpenseRequest $request): array
    {
        $data = $request->validated();
        $type = $data['expense_type'] ?? 'IN_CASH';

        return [
            'expense_type' => $type,
            'installments' => $type === 'IN_INSTALLMENTS' ? (int) $data['installments'] : 1,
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
