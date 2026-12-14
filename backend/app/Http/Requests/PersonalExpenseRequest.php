<?php

namespace App\Http\Requests;

use App\Support\InstallmentSchedule;
use App\Support\SpendingCategory;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Corpo de criar e editar um lançamento privado de "Meus gastos" (feature
 * 20261206-controle-de-gastos-pessoais, plan §3.2 e D3, TASK-715). Os mesmos campos nas duas rotas.
 *
 * A data vale na mesma faixa da consulta mensal: de 01/01/2020 até o último dia do mês atual, para o
 * lançamento nunca sumir da própria tela. O valor é positivo, com até 2 casas decimais e cabe na coluna
 * `decimal(10,2)`.
 *
 * Tipo (feature 20261213-meus-gastos-tipo-de-despesa, plan §2): `expense_type` é `IN_CASH` (padrão, para o
 * cliente antigo), `IN_INSTALLMENTS` ou `FIXED`, como em `ex_expenses`. Só a Parcelada pede `installments`
 * (2 a `InstallmentSchedule::MAX_INSTALLMENTS`, a regra do grupo) e nela `amount` é o total. Nos outros
 * tipos `installments` é ignorado.
 */
class PersonalExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public const TYPES = ['IN_CASH', 'IN_INSTALLMENTS', 'FIXED'];

    public function rules(): array
    {
        $installments = $this->input('expense_type') === 'IN_INSTALLMENTS';

        return [
            'expense_type' => ['nullable', 'string', Rule::in(self::TYPES)],
            'installments' => $installments
                ? ['required', 'integer', 'min:2', 'max:'.InstallmentSchedule::MAX_INSTALLMENTS]
                : ['nullable'],
            'description' => ['required', 'string', 'max:120'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:'.Carbon::now()->endOfMonth()->toDateString()],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'category' => ['nullable', 'string', Rule::in(SpendingCategory::keys())],
        ];
    }

    /**
     * A série precisa caber na coluna `date` (ano até 9999), a mesma conferência dos controllers do grupo.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || $this->input('expense_type') !== 'IN_INSTALLMENTS') {
                return;
            }

            if (! InstallmentSchedule::fits((string) $this->input('date'), (int) $this->input('installments'))) {
                $validator->errors()->add('installments', 'Com essa data de início, a última parcela passa do limite de datas.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'description.required' => 'Informe a descrição.',
            'description.max' => 'A descrição pode ter até 120 caracteres.',
            'date.required' => 'Informe a data.',
            'date.date_format' => 'Informe a data no formato AAAA-MM-DD.',
            'date.after_or_equal' => 'Informe uma data a partir de janeiro de 2020.',
            'date.before_or_equal' => 'Informe uma data até o fim do mês atual.',
            'amount.required' => 'Informe o valor.',
            'amount.numeric' => 'Informe um valor válido.',
            'amount.gt' => 'O valor precisa ser maior que zero.',
            'amount.max' => 'O valor é alto demais.',
            'amount.decimal' => 'O valor pode ter no máximo 2 casas decimais.',
            'expense_type.in' => 'Escolha um tipo da lista.',
            'installments.required' => 'Informe em quantas parcelas.',
            'installments.integer' => 'Informe o número de parcelas.',
            'installments.min' => 'Uma despesa parcelada tem pelo menos 2 parcelas.',
            'installments.max' => 'No máximo '.InstallmentSchedule::MAX_INSTALLMENTS.' parcelas.',
            'category.in' => 'Escolha uma categoria da lista.',
        ];
    }
}
