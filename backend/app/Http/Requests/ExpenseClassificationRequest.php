<?php

namespace App\Http\Requests;

use App\Support\SpendingCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Corpo de `PUT /api/me/spending/classifications/{expenseId}` (feature 20261206-controle-de-gastos-pessoais,
 * plan §3.2, TASK-716): a categoria da lista fixa, ou `null` para tirar a classificação.
 */
class ExpenseClassificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category' => ['present', 'nullable', 'string', Rule::in(SpendingCategory::keys())],
        ];
    }

    public function messages(): array
    {
        return [
            'category.present' => 'Informe a categoria, ou null para remover.',
            'category.in' => 'Escolha uma categoria da lista.',
        ];
    }
}
