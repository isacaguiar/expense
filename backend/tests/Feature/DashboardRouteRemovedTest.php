<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * `GET /api/dashboard` foi removida: era um stub autenticado que devolvia só uma mensagem fixa e o modelo `User`
 * inteiro, sem calcular nada (item 089 do backlog, feature 20261221-remover-rota-api-dashboard). A visão financeira
 * do usuário é `GET /api/me/overview`. Estes testes travam a remoção: a rota não existe, então o roteador responde
 * `404` antes de qualquer middleware, com ou sem token. Não é `405` porque nenhum outro método usa o mesmo URI.
 */
class DashboardRouteRemovedTest extends TestCase
{
    use DatabaseTransactions;

    public function test_dashboard_with_a_valid_token_is_not_found(): void
    {
        $token = auth('api')->login(User::factory()->create());

        $this->withToken($token)->getJson('/api/dashboard')->assertNotFound();
    }

    public function test_dashboard_without_a_token_is_not_found_and_not_unauthorized(): void
    {
        // Com a rota registrada, o `jwt.auth` responderia 401. `404` prova que a rota deixou de existir.
        $this->getJson('/api/dashboard')->assertNotFound();
    }
}
