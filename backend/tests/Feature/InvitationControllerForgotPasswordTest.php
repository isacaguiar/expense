<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class InvitationControllerForgotPasswordTest extends TestCase
{
    use DatabaseTransactions;

    public function test_mail_failure_does_not_change_password_logs_error_and_does_not_block_retry(): void
    {
        $user = User::factory()->create(['password' => 'senha-original']);

        Log::spy();
        Mail::shouldReceive('send')->once()->andThrow(new \Exception('smtp indisponível'));

        $response = $this->postJson('/api/forgot-password', ['email' => $user->email]);

        $response->assertStatus(500);
        $this->assertTrue(Hash::check('senha-original', $user->refresh()->password));
        Log::shouldHaveReceived('error')->once();
        $this->assertFalse(Cache::has('password-reset-rate:'.$user->email));
    }

    /** Backlog 165 (TASK-683): o log leva o `user_id` e só a classe da exceção, sem o e-mail nem a mensagem. */
    public function test_mail_failure_logs_user_id_and_only_the_exception_class(): void
    {
        $user = User::factory()->create();

        Log::spy();
        Mail::shouldReceive('send')->once()->andThrow(new \Exception('smtp: sentinela-recusou '.$user->email));

        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertStatus(500);

        $logged = [];
        Log::shouldHaveReceived('error')
            ->withArgs(function ($message, $context = []) use (&$logged, $user) {
                if ($message !== 'Falha ao enviar e-mail de recuperação de senha') {
                    return false;
                }
                $logged = $context;

                return $context === ['user_id' => $user->id, 'exception' => \Exception::class];
            })
            ->once();
        $this->assertStringNotContainsString('sentinela', json_encode($logged));
        $this->assertStringNotContainsString($user->email, json_encode($logged));
    }

    public function test_successful_send_keeps_password_unchanged_and_sets_rate_limit(): void
    {
        $user = User::factory()->create(['password' => 'senha-original']);

        Mail::shouldReceive('send')->once();

        $response = $this->postJson('/api/forgot-password', ['email' => $user->email]);

        $response->assertStatus(200);
        $this->assertTrue(Hash::check('senha-original', $user->refresh()->password));
        $this->assertTrue(Cache::has('password-reset-rate:'.$user->email));
    }

    // Regressão: o link já chegou a ser montado com url() (APP_URL, domínio
    // da API) -- ver docs/bugfix/20260921-cadastro-codigo-email-nao-chega.md.
    // forgotPassword usa Mail::send($view, $data, $closure) bruto (não um
    // Mailable), então a única forma de inspecionar o link é capturar o
    // argumento $data passado ao Mail::send mockado.
    public function test_reset_link_points_to_the_frontend_domain(): void
    {
        $user = User::factory()->create(['password' => 'senha-original']);

        Mail::shouldReceive('send')->once()->with(
            'email.password-reset',
            Mockery::on(function (array $data) {
                return isset($data['resetLink'])
                    && str_starts_with($data['resetLink'], config('services.frontend_app_url'))
                    && ! str_starts_with($data['resetLink'], config('app.url'));
            }),
            Mockery::any()
        );

        $response = $this->postJson('/api/forgot-password', ['email' => $user->email]);

        $response->assertStatus(200);
    }

    // BL-121: o link era montado por concatenação, e o '+' do e-mail virava espaço no query
    // string ('a+b@x.com' chegava como 'a b@x.com' e o /verify respondia 422).
    public function test_reset_link_carries_an_email_with_plus_sign_intact(): void
    {
        $user = User::factory()->create(['email' => 'nome+tag@exemplo.com', 'password' => 'senha-original']);
        $link = null;

        Mail::shouldReceive('send')->once()->with(
            'email.password-reset',
            Mockery::on(function (array $data) use (&$link) {
                $link = $data['resetLink'] ?? null;

                return true;
            }),
            Mockery::any()
        );

        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertStatus(200);

        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        $this->assertSame('nome+tag@exemplo.com', $query['email']);
        $this->assertSame(Cache::get('password-reset-token:'.$user->email), $query['token']);
    }

    public function test_second_request_right_after_success_is_rate_limited(): void
    {
        $user = User::factory()->create(['password' => 'senha-original']);

        Mail::shouldReceive('send')->once();

        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertStatus(200);

        $response = $this->postJson('/api/forgot-password', ['email' => $user->email]);

        $response->assertStatus(429);
    }

    public function test_full_reset_flow_updates_password_via_verify(): void
    {
        $user = User::factory()->create(['password' => 'senha-original']);

        Mail::shouldReceive('send')->once();
        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertStatus(200);

        $token = Cache::get('password-reset-token:'.$user->email);
        $this->assertNotNull($token);

        Mail::shouldReceive('send')->once(); // e-mail de confirmação enviado por verify()

        $response = $this->postJson('/api/invitations/verify', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'senha-nova-123',
            'password_confirmation' => 'senha-nova-123',
        ]);

        $response->assertStatus(200);
        $this->assertTrue(Hash::check('senha-nova-123', $user->refresh()->password));
        $this->assertFalse(Hash::check('senha-original', $user->password));
    }
}
