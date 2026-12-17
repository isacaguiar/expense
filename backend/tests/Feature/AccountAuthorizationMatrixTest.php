<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * TASK-880 (feature 20261116-exclusao-de-conta, plan §11 e §12): matriz de autorização das três rotas da conta.
 * Sem token, token de conta desativada ou excluída: 401. A conta A nunca afeta a B, nem quando o corpo traz o
 * `id` ou o e-mail da B. O limiter `account` é por pessoa.
 */
class AccountAuthorizationMatrixTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function routes(): array
    {
        return [
            'deactivate' => ['POST', '/api/user/deactivate'],
            'destroy' => ['DELETE', '/api/user'],
            'impact' => ['GET', '/api/user/account-impact'],
        ];
    }

    private function freshRequest(): void
    {
        auth()->forgetGuards();
        app('tymon.jwt')->unsetToken();
        auth()->shouldUse('api');
    }

    private function person(): User
    {
        return User::factory()->create(['password' => Hash::make('senha-correta')]);
    }

    private function call_(string $method, string $uri, ?string $token, array $payload = [])
    {
        $this->freshRequest();
        $request = $token === null ? $this : $this->withToken($token);

        return $request->json($method, $uri, $payload);
    }

    /** @dataProvider routes */
    public function test_without_a_token_it_is_401(string $method, string $uri): void
    {
        $this->call_($method, $uri, null, ['password' => 'senha-correta'])->assertStatus(401);
    }

    /** @dataProvider routes */
    public function test_a_deactivated_accounts_token_is_401_and_changes_nothing(string $method, string $uri): void
    {
        $user = $this->person();
        $token = auth('api')->login($user);
        $user->forceFill(['deactivated_at' => now()->subMinute()])->save();

        $this->call_($method, $uri, $token, ['password' => 'senha-correta'])->assertStatus(401);

        $this->assertFalse($user->fresh()->isAnonymized());
    }

    /** @dataProvider routes */
    public function test_a_deleted_accounts_token_is_401(string $method, string $uri): void
    {
        $user = $this->person();
        $token = auth('api')->login($user);
        $user->forceFill(['anonymized_at' => now()->subMinute()])->save();

        $this->call_($method, $uri, $token, ['password' => 'senha-correta'])->assertStatus(401);
    }

    /** @dataProvider routes */
    public function test_a_token_from_before_the_last_reactivation_is_401(string $method, string $uri): void
    {
        $user = $this->person();
        $token = auth('api')->login($user);
        $user->forceFill(['sessions_valid_after' => now()->addMinute()])->save();

        $this->call_($method, $uri, $token, ['password' => 'senha-correta'])->assertStatus(401);
    }

    public function test_the_deactivation_of_a_never_touches_b_even_with_bs_data_in_the_body(): void
    {
        $a = $this->person();
        $b = $this->person();

        $this->call_('POST', '/api/user/deactivate', auth('api')->login($a), [
            'password' => 'senha-correta', 'id' => $b->id, 'user_id' => $b->id, 'email' => $b->email,
        ])->assertStatus(200);

        $this->assertNotNull($a->fresh()->deactivated_at);
        $this->assertNull($b->fresh()->deactivated_at);
    }

    public function test_the_deletion_of_a_never_touches_b_even_with_bs_data_in_the_body(): void
    {
        $a = $this->person();
        $b = $this->person();
        $bName = $b->name;

        $this->call_('DELETE', '/api/user', auth('api')->login($a), [
            'password' => 'senha-correta', 'id' => $b->id, 'user_id' => $b->id, 'email' => $b->email,
        ])->assertStatus(200);

        $this->assertTrue($a->fresh()->isAnonymized());
        $this->assertFalse($b->fresh()->isAnonymized());
        $this->assertSame($bName, $b->fresh()->name);
    }

    public function test_confirming_with_bs_password_does_not_authorize_a(): void
    {
        $a = User::factory()->create(['password' => Hash::make('senha-da-a')]);
        $b = User::factory()->create(['password' => Hash::make('senha-da-b')]);

        $this->call_('DELETE', '/api/user', auth('api')->login($a), ['password' => 'senha-da-b'])->assertStatus(422);

        $this->assertFalse($a->fresh()->isAnonymized());
        $this->assertFalse($b->fresh()->isAnonymized());
    }

    public function test_the_impact_shows_only_the_callers_data(): void
    {
        $a = $this->person();
        $b = $this->person();

        $response = $this->call_('GET', '/api/user/account-impact', auth('api')->login($a))->assertStatus(200);

        $this->assertSame(['groups_count', 'blocking'], array_keys($response->json()));
    }

    public function test_the_limiter_is_per_person(): void
    {
        $a = $this->person();
        $b = $this->person();
        $tokenA = auth('api')->login($a);
        $tokenB = auth('api')->login($b);

        for ($i = 0; $i < 5; $i++) {
            $this->call_('GET', '/api/user/account-impact', $tokenA)->assertStatus(200);
        }
        $this->call_('GET', '/api/user/account-impact', $tokenA)->assertStatus(429);
        $this->call_('GET', '/api/user/account-impact', $tokenB)->assertStatus(200);
    }
}
