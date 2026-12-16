<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccountLifecycleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * TASK-863 (feature 20261116-exclusao-de-conta): reativação pela recuperação de senha.
 */
class AccountReactivationTest extends TestCase
{
    use DatabaseTransactions;

    private function deactivated(): User
    {
        $user = User::factory()->create(['password' => Hash::make('senha-antiga')]);
        $user->forceFill(['deactivated_at' => now()->subHour()])->save();

        return $user;
    }

    private function verify(User $user, string $cacheKey, string $password = 'senha-nova-123')
    {
        $token = bin2hex(random_bytes(16));
        Cache::put($cacheKey.$user->email, $token, now()->addMinutes(30));

        return $this->postJson('/api/invitations/verify', [
            'email' => $user->email,
            'token' => $token,
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }

    private function freshRequest(): void
    {
        auth()->forgetGuards();
        app('tymon.jwt')->unsetToken();
    }

    public function test_reactivate_clears_the_mark_and_sets_sessions_valid_after_in_one_write(): void
    {
        $user = $this->deactivated();

        app(AccountLifecycleService::class)->reactivate($user);

        $fresh = $user->fresh();
        $this->assertNull($fresh->deactivated_at);
        $this->assertNotNull($fresh->sessions_valid_after);
        $this->assertEqualsWithDelta(now()->getTimestamp(), $fresh->sessions_valid_after->getTimestamp(), 3);
        $this->assertSame(0, $fresh->sessions_valid_after->micro);
    }

    public function test_reset_token_reactivates_a_deactivated_account(): void
    {
        Mail::fake();
        $user = $this->deactivated();

        $this->verify($user, 'password-reset-token:')
            ->assertStatus(200)
            ->assertJsonPath('message', 'Conta reativada e senha definida.');

        $fresh = $user->fresh();
        $this->assertNull($fresh->deactivated_at);
        $this->assertTrue(Hash::check('senha-nova-123', $fresh->password));
    }

    public function test_invitation_token_sets_the_password_but_keeps_the_account_deactivated(): void
    {
        Mail::fake();
        $user = $this->deactivated();

        $this->verify($user, 'invitation-token:')
            ->assertStatus(200)
            ->assertJsonPath('message', 'Senha definida com sucesso.');

        $fresh = $user->fresh();
        $this->assertNotNull($fresh->deactivated_at);
        $this->assertNull($fresh->sessions_valid_after);
        $this->assertTrue(Hash::check('senha-nova-123', $fresh->password));
    }

    public function test_active_account_and_invalid_token_behave_as_before(): void
    {
        Mail::fake();
        $active = User::factory()->create();

        $this->verify($active, 'password-reset-token:')
            ->assertStatus(200)
            ->assertJsonPath('message', 'Senha definida com sucesso.');
        $this->assertNull($active->fresh()->sessions_valid_after);

        $user = $this->deactivated();
        $this->postJson('/api/invitations/verify', [
            'email' => $user->email,
            'token' => 'invalido',
            'password' => 'senha-nova-123',
            'password_confirmation' => 'senha-nova-123',
        ])->assertStatus(401);
        $this->assertNotNull($user->fresh()->deactivated_at);
    }

    public function test_after_reactivation_login_works_the_old_token_stays_dead_and_a_new_one_is_valid(): void
    {
        Mail::fake();
        $user = User::factory()->create(['password' => Hash::make('senha-antiga')]);
        $oldToken = auth('api')->login($user);

        // Desativa: o aparelho antigo perde a sessão e a pessoa reativa logo em seguida (< 60 min).
        $this->travel(2)->seconds();
        $user->forceFill(['deactivated_at' => now()])->save();
        $this->travel(2)->seconds();

        $this->freshRequest();
        $this->verify($user, 'password-reset-token:')->assertStatus(200);

        $this->freshRequest();
        $this->withToken($oldToken)->getJson('/api/me')->assertStatus(401);

        $this->freshRequest();
        $login = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'senha-nova-123'])
            ->assertStatus(200);

        $this->freshRequest();
        $this->withToken($login->json('access_token'))->getJson('/api/me')->assertStatus(200);
    }
}
