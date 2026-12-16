<?php

namespace App\Services;

use App\Models\User;

/**
 * O único lugar que altera o estado de uma conta (feature 20261116-exclusao-de-conta, plan §3):
 * desativar, reativar e anonimizar. Esta classe cresce nas tasks seguintes; por ora só `reactivate`.
 */
class AccountLifecycleService
{
    /**
     * Reativa a conta: limpa `deactivated_at` e grava `sessions_valid_after` numa escrita só (plan C5).
     *
     * O middleware `account.active` recusa o token cujo `iat` é estritamente menor que `sessions_valid_after`,
     * então um token emitido antes da desativação nunca volta a valer e o emitido a partir daqui vale. A coluna
     * é `timestamp` sem fração (o MySQL arredonda): `startOfSecond()` evita que o arredondamento suba 1 s e
     * deixe um token emitido no mesmo instante antes da marca.
     */
    public function reactivate(User $user): void
    {
        $user->forceFill([
            'deactivated_at' => null,
            'sessions_valid_after' => now()->startOfSecond(),
        ])->save();
    }
}
