<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountConfirmationRequest;
use App\Services\AccountLifecycleService;
use Illuminate\Http\Request;

/**
 * Desativar e excluir a própria conta (feature 20261116-exclusao-de-conta, plan §4). Toda ação confirma a
 * pessoa (D1-A) e responde 429 acima de 5 por minuto (limiter `account`); só mexe na conta de quem pede.
 */
class AccountController extends Controller
{
    /**
     * O que a exclusão encontraria hoje (C6): leitura informativa, sem gravar e sem travar. O `destroy` real
     * recalcula tudo sob lock. Só `groups_count` e `blocking` saem; as contagens de "Meus gastos" ficam no
     * serviço (o diálogo as descreve em texto fixo).
     */
    public function impact(Request $request, AccountLifecycleService $accounts)
    {
        $report = $accounts->anonymize($request->user('api'), dryRun: true);

        return response()->json([
            'groups_count' => $report['groups_count'],
            'blocking' => $report['blocking'],
        ]);
    }

    public function deactivate(AccountConfirmationRequest $request, AccountLifecycleService $accounts)
    {
        $accounts->deactivate($request->user('api'));

        // Põe o token usado na blacklist; o middleware `account.active` derruba os demais.
        auth('api')->logout();

        return response()->json(['message' => 'Conta desativada.']);
    }
}
