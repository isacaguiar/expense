<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Barra, depois do `jwt.auth`, a conta que deixou de valer (feature 20261116-exclusao-de-conta, plan §2):
 *
 *  - desativada (`deactivated_at`) ou excluída (`anonymized_at`): todo token já emitido responde 401, em qualquer
 *    aparelho (RD2);
 *  - token emitido **antes** de `sessions_valid_after` (o instante da última reativação): responde 401, para que um
 *    token de antes da desativação não volte a valer quando a conta é reativada em menos de 60 minutos (C5). O
 *    token emitido no mesmo segundo da reativação vale: a recusa é por `iat` estritamente menor.
 *
 * O corpo é o mesmo do login com credencial inválida, para a resposta não dizer em que estado a conta está.
 * Como o `jwt.auth` do Tymon não está em `$middlewarePriority`, a ordem declarada na rota é a executada.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = auth('api');
        $user = $guard->user();

        if ($user === null) {
            // Sem usuário o `jwt.auth` já respondeu 401; aqui não há nada a decidir.
            return $next($request);
        }

        if (! $user->receivesNotices()) {
            return $this->unauthorized();
        }

        $validAfter = $user->sessions_valid_after;
        if ($validAfter !== null && (int) $guard->payload()->get('iat') < $validAfter->getTimestamp()) {
            return $this->unauthorized();
        }

        return $next($request);
    }

    private function unauthorized(): Response
    {
        return response()->json(['error' => 'Não autorizado'], 401);
    }
}
