<?php

namespace App\Services;

use App\Mail\AccountDeactivatedMail;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * O único lugar que altera o estado de uma conta (feature 20261116-exclusao-de-conta, plan §3):
 * desativar, reativar e anonimizar. Esta classe cresce nas tasks seguintes; por ora `deactivate` e `reactivate`.
 */
class AccountLifecycleService
{
    /**
     * Desativa a conta (R1, RD1): uma escrita só, sem lock de grupo e sem tocar em mais nada. Despesas, parcelas,
     * participações, "Meus gastos" e o adiantamento ficam como estão (R17, CA-42). O aviso único por e-mail
     * sai depois da escrita; se falhar, vira `Log::error` só com o `user_id` e a desativação continua valendo.
     */
    public function deactivate(User $user): void
    {
        $user->forceFill(['deactivated_at' => now()])->save();

        Log::info('Conta desativada', ['user_id' => $user->id]);

        try {
            Mail::to($user->email)->send(new AccountDeactivatedMail($user->name));
        } catch (Throwable $e) {
            Log::error('Falha ao enviar o aviso de conta desativada', [
                'user_id' => $user->id,
                'exception' => $e::class,
            ]);
        }
    }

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
