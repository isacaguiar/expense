<?php

namespace Tests\Feature;

use App\Http\Requests\AccountConfirmationRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * TASK-867 (feature 20261116-exclusao-de-conta, plan §4): limiter `account`, confirmação da D1-A e `has_password`.
 * As rotas reais de desativar e excluir chegam nas tasks 869 e 878; aqui uma rota de teste, com a mesma pilha
 * de middlewares, exercita o `AccountConfirmationRequest` e o limiter.
 */
class AccountConfirmationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Route::middleware(['throttle:account', 'jwt.auth', 'account.active'])
            ->post('/api/_test/account-confirm', fn (AccountConfirmationRequest $request) => response()->json(['ok' => true]));
    }

    private function freshRequest(): void
    {
        auth()->forgetGuards();
        app('tymon.jwt')->unsetToken();
        auth()->shouldUse('api');
    }

    private function confirmAs(User $user, array $payload)
    {
        $token = auth('api')->login($user);
        $this->freshRequest();

        return $this->withToken($token)->postJson('/api/_test/account-confirm', $payload);
    }

    public function test_account_with_password_accepts_the_correct_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('senha-correta')]);

        $this->confirmAs($user, ['password' => 'senha-correta'])->assertStatus(200);
    }

    public function test_account_with_password_refuses_a_wrong_or_missing_password_with_422_on_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('senha-correta')]);

        $this->confirmAs($user, ['password' => 'errada'])->assertStatus(422)->assertJsonValidationErrors('password');
        $this->confirmAs($user, [])->assertStatus(422)->assertJsonValidationErrors('password');
        // O e-mail certo não substitui a senha de quem tem senha.
        $this->confirmAs($user, ['email' => $user->email])->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_account_without_password_accepts_its_own_email_ignoring_case(): void
    {
        $user = User::factory()->create(['email' => 'Maria.Silva@Example.com']);
        $user->forceFill(['password' => null])->save();

        $this->confirmAs($user->fresh(), ['email' => 'MARIA.silva@example.COM'])->assertStatus(200);
    }

    public function test_account_without_password_refuses_another_or_missing_email_with_422_on_email(): void
    {
        $user = User::factory()->create(['email' => 'maria@example.com']);
        $user->forceFill(['password' => null])->save();
        $user = $user->fresh();

        $this->confirmAs($user, ['email' => 'outra@example.com'])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->confirmAs($user, [])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->confirmAs($user, ['password' => 'qualquer'])->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_the_limiter_allows_five_per_minute_per_user_and_then_429(): void
    {
        $user = User::factory()->create(['password' => Hash::make('senha-correta')]);

        for ($i = 0; $i < 5; $i++) {
            $this->confirmAs($user, ['password' => 'errada'])->assertStatus(422);
        }
        $this->confirmAs($user, ['password' => 'senha-correta'])->assertStatus(429);

        // Outro usuário tem a própria cota.
        $other = User::factory()->create(['password' => Hash::make('outra-senha')]);
        $this->confirmAs($other, ['password' => 'outra-senha'])->assertStatus(200);
    }

    public function test_calls_without_a_token_spend_no_limit(): void
    {
        $user = User::factory()->create(['password' => Hash::make('senha-correta')]);

        for ($i = 0; $i < 8; $i++) {
            $this->postJson('/api/_test/account-confirm', ['password' => 'x'])->assertStatus(401);
        }

        $this->confirmAs($user, ['password' => 'senha-correta'])->assertStatus(200);
    }

    public function test_me_exposes_has_password_without_changing_other_fields(): void
    {
        $withPassword = User::factory()->create(['password' => Hash::make('senha-correta')]);
        $google = User::factory()->create();
        $google->forceFill(['password' => null])->save();

        $a = $this->getJsonAs($withPassword);
        $b = $this->getJsonAs($google->fresh());

        $a->assertStatus(200)->assertJsonPath('has_password', true);
        $b->assertStatus(200)->assertJsonPath('has_password', false);
        $a->assertJsonStructure(['id', 'email', 'max_groups_per_user', 'pix_status', 'share_contact']);
        $this->assertArrayNotHasKey('password', $a->json());
    }

    private function getJsonAs(User $user)
    {
        $token = auth('api')->login($user);
        $this->freshRequest();

        return $this->withToken($token)->getJson('/api/me');
    }
}
