<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupInvitation;
use App\Models\User;
use App\Services\PreRegistrationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * TASK-866 (feature 20261116-exclusao-de-conta): as portas de entrada por e-mail diante de conta desativada.
 */
class DeactivatedAccountEmailEntryPointsTest extends TestCase
{
    use DatabaseTransactions;

    private function deactivated(): User
    {
        $user = User::factory()->create(['password' => Hash::make('senha-antiga')]);
        $user->forceFill(['deactivated_at' => now()])->save();

        return $user;
    }

    /** Pré-cadastro iniciado enquanto o e-mail ainda não tinha conta; a conta (desativada) surge antes do código. */
    private function startThenCreateAccount(string $email, ?string $deactivatedAt): array
    {
        $service = app(PreRegistrationService::class);
        $handle = $service->start([
            'name' => 'Maria', 'email' => $email, 'password' => 'senha-forte-123', 'whatsapp' => null,
        ]);
        $mailable = Mail::mailer()->getSymfonyTransport()->messages()->last();
        preg_match('/class="code">\s*(\d{6})\s*</', $mailable->getOriginalMessage()->getHtmlBody(), $m);

        $user = User::factory()->create(['email' => $email]);
        if ($deactivatedAt !== null) {
            $user->forceFill(['deactivated_at' => $deactivatedAt])->save();
        }

        return [$service, $handle, $m[1]];
    }

    public function test_verify_of_pre_registration_points_a_deactivated_account_to_password_recovery(): void
    {
        [$service, $handle, $code] = $this->startThenCreateAccount('mia-'.uniqid().'@example.com', now()->toDateTimeString());
        $email = User::latest('id')->first()->email;

        try {
            $service->confirm($email, $handle, $code);
            $this->fail('Deveria recusar.');
        } catch (ValidationException $e) {
            $this->assertSame(
                'Esta conta está desativada. Use "Esqueci minha senha" para reativá-la.',
                $e->errors()['email'][0]
            );
        }
    }

    public function test_verify_of_pre_registration_keeps_todays_message_for_an_active_account(): void
    {
        [$service, $handle, $code] = $this->startThenCreateAccount('ivo-'.uniqid().'@example.com', null);
        $email = User::latest('id')->first()->email;

        try {
            $service->confirm($email, $handle, $code);
            $this->fail('Deveria recusar.');
        } catch (ValidationException $e) {
            $this->assertSame('Este e-mail já está cadastrado. Faça login para continuar.', $e->errors()['email'][0]);
        }
    }

    public function test_start_answers_the_same_for_active_and_deactivated_emails(): void
    {
        $active = User::factory()->create();
        $deactivated = $this->deactivated();
        $body = fn (User $u) => $this->postJson('/api/pre-register', [
            'name' => 'Teste', 'email' => $u->email, 'password' => 'senha-forte-123',
            'password_confirmation' => 'senha-forte-123',
        ]);

        $a = $body($active);
        $d = $body($deactivated);

        $this->assertSame($a->getStatusCode(), $d->getStatusCode());
        $this->assertSame(
            array_keys($a->json('errors') ?? []),
            array_keys($d->json('errors') ?? [])
        );
        $this->assertSame($a->json('errors.email'), $d->json('errors.email'));
    }

    public function test_invite_to_a_deactivated_account_is_pending_without_mail_and_without_a_new_account(): void
    {
        Mail::fake();
        $deactivated = $this->deactivated();
        $inviter = User::factory()->create();
        $group = Group::create(['name' => 'Casa']);
        $group->members()->attach($inviter->id);
        $before = User::count();

        $this->withToken(auth('api')->login($inviter))
            ->postJson("/api/groups/{$group->id}/members", ['email' => $deactivated->email])
            ->assertStatus(201)
            ->assertJsonPath('pending', true);

        $this->assertSame($before, User::count());
        $this->assertDatabaseHas('ex_group_invitations', [
            'group_id' => $group->id,
            'user_id' => $deactivated->id,
            'status' => GroupInvitation::STATUS_PENDING,
        ]);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_the_pending_invitation_shows_up_after_reactivation(): void
    {
        Mail::fake();
        $deactivated = $this->deactivated();
        $inviter = User::factory()->create();
        $group = Group::create(['name' => 'Casa']);
        $group->members()->attach($inviter->id);
        $this->withToken(auth('api')->login($inviter))
            ->postJson("/api/groups/{$group->id}/members", ['email' => $deactivated->email])->assertStatus(201);

        app(\App\Services\AccountLifecycleService::class)->reactivate($deactivated);

        $token = auth('api')->login($deactivated->fresh());
        auth()->forgetGuards();
        app('tymon.jwt')->unsetToken();
        auth()->shouldUse('api');
        $response = $this->withToken($token)->getJson('/api/me/invitations');

        $response->assertStatus(200);
        $this->assertStringContainsString('"Casa"', json_encode($response->json(), JSON_UNESCAPED_UNICODE));
    }
}
