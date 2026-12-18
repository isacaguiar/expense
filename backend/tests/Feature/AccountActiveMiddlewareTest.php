<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * O middleware `account.active` (feature 20261116-exclusao-de-conta, TASK-876, plan §2): depois do `jwt.auth`,
 * recusa com 401 a conta desativada ou anonimizada e o token emitido antes de `sessions_valid_after`.
 */
class AccountActiveMiddlewareTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function tokenFor(User $user): string
    {
        return auth('api')->login($user);
    }

    /**
     * Uma requisição "de outro processo": o guard e o `JWT` guardam na memória do teste o usuário e o token do último
     * `login()`; numa requisição real cada um nasce do zero, lendo o token do cabeçalho e o usuário do banco.
     */
    private function freshRequest(string $token, string $method, string $uri)
    {
        auth()->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken($token)->json($method, $uri);
    }

    private function mark(User $user, array $columns): void
    {
        DB::table('ex_users')->where('id', $user->id)->update($columns);
    }

    public function test_an_active_account_gets_200(): void
    {
        $user = User::factory()->create();

        $this->freshRequest($this->tokenFor($user), 'GET', '/api/me')->assertOk();
    }

    public function test_a_deactivated_account_gets_401_with_the_same_body_as_the_login(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $this->mark($user, ['deactivated_at' => now()]);

        $this->freshRequest($token, 'GET', '/api/me')->assertStatus(401)->assertExactJson(['error' => 'Não autorizado']);
    }

    public function test_an_anonymized_account_gets_401(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $this->mark($user, ['anonymized_at' => now()]);

        $this->freshRequest($token, 'GET', '/api/me')->assertStatus(401)->assertExactJson(['error' => 'Não autorizado']);
    }

    public function test_both_tokens_issued_before_the_deactivation_get_401(): void
    {
        $user = User::factory()->create();
        $first = $this->tokenFor($user);
        $second = $this->tokenFor($user);
        $this->mark($user, ['deactivated_at' => now()]);

        $this->freshRequest($first, 'GET', '/api/me')->assertStatus(401);
        $this->freshRequest($second, 'GET', '/api/me')->assertStatus(401);
    }

    public function test_a_token_issued_before_sessions_valid_after_gets_401_and_a_later_or_equal_one_gets_200(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $user = User::factory()->create();
        $old = $this->tokenFor($user);

        Carbon::setTestNow('2026-12-16 10:30:00');
        $this->mark($user, ['sessions_valid_after' => '2026-12-16 10:30:00']);
        $sameSecond = $this->tokenFor($user);

        Carbon::setTestNow('2026-12-16 10:31:00');
        $later = $this->tokenFor($user);

        $this->freshRequest($old, 'GET', '/api/me')->assertStatus(401);
        $this->freshRequest($sameSecond, 'GET', '/api/me')->assertOk();
        $this->freshRequest($later, 'GET', '/api/me')->assertOk();
    }

    public function test_a_request_without_a_token_gets_the_401_of_jwt_auth(): void
    {
        $this->getJson('/api/me')->assertStatus(401);
    }

    public function test_the_middleware_does_not_throw_without_an_authenticated_user(): void
    {
        $response = (new EnsureAccountIsActive)->handle(Request::create('/api/me'), fn () => response('passou'));

        $this->assertSame('passou', $response->getContent());
    }

    public function test_logout_of_a_deactivated_account_gets_401(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $this->mark($user, ['deactivated_at' => now()]);

        $this->freshRequest($token, 'POST', '/api/logout')->assertStatus(401);
    }
}
