<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * TASK-862 (feature 20261116-exclusao-de-conta): login por senha de conta desativada.
 */
class AuthControllerLoginDeactivatedAccountTest extends TestCase
{
    use DatabaseTransactions;

    private function deactivated(): User
    {
        $user = User::factory()->create(['password' => Hash::make('senha-correta')]);
        $user->forceFill(['deactivated_at' => now()->subHour()])->save();

        return $user;
    }

    public function test_correct_password_of_a_deactivated_account_is_refused_with_403_and_no_token(): void
    {
        $user = $this->deactivated();

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'senha-correta',
        ]);

        $response->assertStatus(403);
        $response->assertJsonMissing(['access_token']);
        $this->assertStringContainsString('Esqueci minha senha', $response->json('error'));
        $this->assertStringContainsString('desativada', $response->json('error'));
    }

    public function test_wrong_password_of_a_deactivated_account_looks_like_an_unknown_account(): void
    {
        $user = $this->deactivated();

        $wrong = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'senha-errada']);
        $unknown = $this->postJson('/api/login', ['email' => 'ninguem@example.test', 'password' => 'senha-errada']);

        $wrong->assertStatus(401);
        $unknown->assertStatus(401);
        $this->assertSame($unknown->getContent(), $wrong->getContent());
    }

    public function test_active_account_still_logs_in(): void
    {
        $user = User::factory()->create(['password' => Hash::make('senha-correta')]);

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'senha-correta'])
            ->assertStatus(200)
            ->assertJsonStructure(['access_token']);
    }

    public function test_the_403_log_carries_only_the_user_id(): void
    {
        $user = $this->deactivated();

        Log::spy();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'senha-correta'])->assertStatus(403);

        Log::shouldHaveReceived('warning')->withArgs(
            fn ($message, $context = []) => str_contains($message, 'desativada')
                && array_keys($context) === ['user_id']
                && $context['user_id'] === $user->id
        )->once();
    }

    public function test_the_refused_login_leaves_no_usable_token(): void
    {
        $user = $this->deactivated();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'senha-correta'])->assertStatus(403);

        $this->assertNull(auth('api')->user());
    }
}
