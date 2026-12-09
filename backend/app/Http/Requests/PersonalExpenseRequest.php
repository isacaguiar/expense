<?php

namespace App\Http\Requests;

use App\Support\SpendingCategory;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Corpo de criar e editar um lançamento privado de "Meus gastos" (feature
 * 20261206-controle-de-gastos-pessoais, plan §3.2 e D3, TASK-715). Os mesmos campos nas duas rotas.
 *
 * A data vale na mesma faixa da consulta mensal: de 01/01/2020 até o último dia do mês atual, para o
 * lançamento nunca sumir da própria tela. O valor é positivo, com até 2 casas decimais e cabe na coluna
 * `decimal(10,2)`.
 */
class PersonalExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:120'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:'.Carbon::now()->endOfMonth()->toDateString()],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'category' => ['nullable', 'string', Rule::in(SpendingCategory::keys())],
        ];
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
            'category.in' => 'Escolha uma categoria da lista.',
        ];
    }
}
