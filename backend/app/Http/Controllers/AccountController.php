<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountConfirmationRequest;
use App\Services\AccountLifecycleService;

/**
 * Desativar e excluir a própria conta (feature 20261116-exclusao-de-conta, plan §4). Toda ação confirma a
 * pessoa (D1-A) e responde 429 acima de 5 por minuto (limiter `account`); só mexe na conta de quem pede.
 */
class AccountController extends Controller
{
    public function deactivate(AccountConfirmationRequest $request, AccountLifecycleService $accounts)
    {
        $accounts->deactivate($request->user('api'));

        // Põe o token usado na blacklist; o middleware `account.active` derruba os demais.
        auth('api')->logout();

        return response()->json(['message' => 'Conta desativada.']);
    }
}
