<?php

namespace Tests\Feature;

use App\Http\Controllers\GroupController;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * `GET /api/me` devolve `share_contact`, a escolha de mostrar o Pix e o WhatsApp aos membros dos grupos, para o perfil
 * abrir já com a opção certa (feature 20261212-privacidade-do-pix-e-whatsapp-aos-membros, TASK-798). A coluna está em
 * `User::$hidden` (sai de qualquer serialização do modelo, para não vazar na lista de membros), então o `/me` a acrescenta
 * de forma explícita. Campo aditivo: o que `/me` já devolvia continua lá (Constitution §4.1).
 */
class AuthControllerMeShareContactTest extends TestCase
{
    use DatabaseTransactions;

    private function meAs(User $user)
    {
        return $this->withToken(auth('api')->login($user))->getJson('/api/me');
    }

    private function userWithChoice(bool $shares): User
    {
        $user = User::factory()->create();
        $user->share_contact = $shares;
        $user->save();

        return $user;
    }

    public function test_me_exposes_share_contact_true_for_an_account_that_shares(): void
    {
        $response = $this->meAs($this->userWithChoice(true))->assertOk();

        $this->assertTrue($response->json('share_contact'));
    }

    public function test_me_exposes_share_contact_false_for_an_account_that_chose_no(): void
    {
        $response = $this->meAs($this->userWithChoice(false))->assertOk();

        $this->assertFalse($response->json('share_contact'));
    }

    public function test_an_account_that_never_chose_comes_with_yes(): void
    {
        $response = $this->meAs(User::factory()->create())->assertOk();

        $this->assertTrue($response->json('share_contact'), 'a opção vale Sim para quem nunca decidiu');
    }

    public function test_me_follows_a_choice_saved_through_the_profile(): void
    {
        $user = User::factory()->create(['name' => 'Nome', 'email' => 'meu@example.com']);
        $profile = ['name' => 'Nome', 'email' => 'meu@example.com'];

        $this->withToken($this->tokenOfFreshCopy($user))->putJson('/api/user/profile', $profile + ['share_contact' => false])->assertOk();
        $this->assertFalse($this->meChoiceOf($user), 'depois de salvar Não, o /me devolve Não');

        $this->withToken($this->tokenOfFreshCopy($user))->putJson('/api/user/profile', $profile + ['share_contact' => true])->assertOk();
        $this->assertTrue($this->meChoiceOf($user), 'depois de salvar Sim, o /me devolve Sim');
    }

    /**
     * Um token para uma cópia do usuário recarregada do banco. Num teste as requisições dividem o mesmo guard, que guarda o
     * usuário do último `login()`; em produção cada requisição é um processo novo e lê do banco. Recarregar a cada requisição
     * simula isso: sem isso, o `/me` devolveria a instância velha e o teste mediria o cache do teste, não a rota.
     */
    private function tokenOfFreshCopy(User $user): string
    {
        return auth('api')->login(User::findOrFail($user->id));
    }

    private function meChoiceOf(User $user): mixed
    {
        return $this->withToken($this->tokenOfFreshCopy($user))->getJson('/api/me')->assertOk()->json('share_contact');
    }

    public function test_me_still_returns_what_it_returned_before(): void
    {
        $user = User::factory()->create(['pix' => 'ana@example.com']);

        $response = $this->meAs($user)->assertOk();

        $this->assertSame($user->id, $response->json('id'));
        $this->assertSame($user->email, $response->json('email'));
        $this->assertSame('ok', $response->json('pix_status'));
        $this->assertSame(GroupController::MAX_GROUPS_CREATED_PER_USER, $response->json('max_groups_per_user'));
    }

    public function test_me_answers_the_choice_of_the_person_who_asks_not_of_anyone_else(): void
    {
        $no = $this->userWithChoice(false);
        $yes = $this->userWithChoice(true);

        $this->assertFalse($this->meAs($no)->assertOk()->json('share_contact'));
        $this->assertTrue($this->meAs($yes)->assertOk()->json('share_contact'));
    }
}
