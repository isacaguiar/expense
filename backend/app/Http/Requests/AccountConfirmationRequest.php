<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;

/**
 * A confirmação de quem desativa ou exclui a própria conta (feature 20261116-exclusao-de-conta, D1-A, plan §4).
 *
 * Conta com senha: exige `password` (erro em `errors.password`). Conta sem senha (`password` nulo, o caso das
 * criadas pelo Google): exige `email` igual ao da conta, sem diferenciar maiúsculas (erro em `errors.email`).
 * O critério é `password !== null`, a mesma informação que `GET /me` devolve como `has_password`.
 */
class AccountConfirmationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('api') !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $user = $this->user('api');

        if ($user->password !== null) {
            return [
                'password' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail) use ($user) {
                    if (! Hash::check((string) $value, $user->password)) {
                        $fail('Senha incorreta.');
                    }
                }],
            ];
        }

        return [
            'email' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail) use ($user) {
                if (mb_strtolower(trim((string) $value)) !== mb_strtolower((string) $user->email)) {
                    $fail('O e-mail informado não é o da conta.');
                }
            }],
        ];
    }
}
