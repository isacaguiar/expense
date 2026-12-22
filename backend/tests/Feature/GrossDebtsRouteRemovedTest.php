<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * `GET /api/groups/{id}/expenses/gross-debts` foi removida: a árvore credor→devedores em valores brutos ficou sem
 * nenhum consumidor quando o Painel unificado apagou a linha expansível do antigo Dashboard, e carregava o contato do
 * credor e a divergência com `settlements` (item 193 do backlog, feature 20261221-remover-endpoint-gross-debts).
 * A fonte da dívida nas telas é `GET /groups/{id}/expenses/summary` (`settlements`).
 *
 * Estes testes travam a remoção: a rota não existe, então o roteador responde `404` antes de qualquer middleware,
 * com ou sem token. Não é `405` porque nenhum outro método usa o mesmo URI.
 */
class GrossDebtsRouteRemovedTest extends TestCase
{
    use DatabaseTransactions;

    public function test_gross_debts_of_a_group_the_user_belongs_to_is_not_found(): void
    {
        // Grupo real e usuário membro de propósito: com um id inexistente o `findOrFail` do método antigo também
        // respondia 404, e o teste passaria sem provar que a rota saiu.
        $member = User::factory()->create();
        $group = Group::create(['name' => 'Grupo do teste', 'created_by' => $member->id, 'closing_day' => 10]);
        $group->members()->attach($member->id);

        $this->withToken(auth('api')->login($member))
            ->getJson("/api/groups/{$group->id}/expenses/gross-debts")
            ->assertNotFound();
    }

    public function test_gross_debts_without_a_token_is_not_found_and_not_unauthorized(): void
    {
        // Com a rota registrada, o `jwt.auth` responderia 401. `404` prova que a rota deixou de existir.
        $this->getJson('/api/groups/1/expenses/gross-debts')->assertNotFound();
    }
}
