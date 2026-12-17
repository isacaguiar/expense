<?php

namespace Tests\Feature;

use App\Mail\AccountDeletedMail;
use App\Models\Expense;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * TASK-878 (feature 20261116-exclusao-de-conta, plan §4 e §6): `DELETE /api/user`, a exclusão definitiva.
 */
class AccountDeleteTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function freshRequest(): void
    {
        auth()->forgetGuards();
        app('tymon.jwt')->unsetToken();
        auth()->shouldUse('api');
    }

    private function deleteAs(User $user, array $payload, ?string $token = null)
    {
        $token ??= auth('api')->login($user);
        $this->freshRequest();

        return $this->withToken($token)->deleteJson('/api/user', $payload);
    }

    private function ana(): User
    {
        return User::factory()->create(['name' => 'Ana Souza', 'password' => Hash::make('senha-correta')]);
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        $counts = [];
        foreach (DB::select('SHOW TABLES') as $row) {
            $table = array_values((array) $row)[0];
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }

    private function blockedScenario(User $ana): Group
    {
        $bruno = User::factory()->create();
        $group = Group::create(['name' => 'Casa', 'created_by' => $bruno->id]);
        $group->members()->attach([$ana->id, $bruno->id]);
        $expense = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-12-03', 'description' => 'Aluguel',
            'expense_type' => 'IN_CASH', 'installments' => 1, 'total_value' => 100, 'group_id' => $group->id,
            'user_creator_id' => $ana->id, 'user_payer_id' => $ana->id, 'deleted' => false,
        ]);
        $expense->payers()->sync([$ana->id, $bruno->id]);
        $expense->quotas()->create(['date_expected' => '2026-12-10', 'number' => 1, 'paid' => false, 'value_quota' => 50]);

        return $group;
    }

    public function test_without_a_token_it_is_401(): void
    {
        $this->deleteJson('/api/user', ['password' => 'x'])->assertStatus(401);
    }

    public function test_a_wrong_confirmation_is_422_and_nothing_changes(): void
    {
        Mail::fake();
        $ana = $this->ana();
        $before = $this->counts();

        $this->deleteAs($ana, ['password' => 'errada'])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->assertSame($before, $this->counts());
        $this->assertFalse($ana->fresh()->isAnonymized());
        Mail::assertNothingSent();
    }

    public function test_a_google_account_without_password_confirms_with_its_email(): void
    {
        Mail::fake();
        $ana = User::factory()->create();
        $ana->forceFill(['password' => null])->save();

        $this->deleteAs($ana->fresh(), ['email' => 'outro@example.com'])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->deleteAs($ana->fresh(), ['email' => strtoupper($ana->email)])->assertStatus(200);

        $this->assertTrue($ana->fresh()->isAnonymized());
    }

    public function test_blocking_is_422_with_the_list_and_changes_nothing(): void
    {
        Mail::fake();
        $ana = $this->ana();
        $group = $this->blockedScenario($ana);
        $before = $this->counts();

        $response = $this->deleteAs($ana, ['password' => 'senha-correta'])->assertStatus(422);

        $this->assertNotEmpty($response->json('message'));
        $this->assertSame($group->id, $response->json('blocking.0.group_id'));
        $this->assertSame('creditor_open_quotas', $response->json('blocking.0.reason'));
        $this->assertSame($before, $this->counts());
        $this->assertFalse($ana->fresh()->isAnonymized());
        Mail::assertNothingSent();
    }

    public function test_success_anonymizes_invalidates_the_token_and_sends_one_notice_to_the_old_address(): void
    {
        Mail::fake();
        $ana = $this->ana();
        $oldEmail = $ana->email;
        $token = auth('api')->login($ana);

        $this->deleteAs($ana, ['password' => 'senha-correta'], $token)
            ->assertStatus(200)->assertJson(['message' => 'Conta excluída.']);

        $this->assertTrue($ana->fresh()->isAnonymized());
        Mail::assertSent(AccountDeletedMail::class, 1);
        Mail::assertSent(AccountDeletedMail::class, fn ($mail) => $mail->hasTo($oldEmail) && $mail->name === 'Ana Souza');

        $this->freshRequest();
        $this->withToken($token)->getJson('/api/me')->assertStatus(401);
    }

    public function test_a_mail_failure_does_not_undo_the_deletion_and_is_logged_without_email_or_name(): void
    {
        Log::spy();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp fora'));
        $ana = $this->ana();

        $this->deleteAs($ana, ['password' => 'senha-correta'])->assertStatus(200);

        $this->assertTrue($ana->fresh()->isAnonymized());
        Log::shouldHaveReceived('error')->withArgs(
            fn ($message, $context = []) => $context === ['user_id' => $ana->id, 'exception' => \RuntimeException::class]
        )->once();
    }

    public function test_the_log_carries_only_the_user_id(): void
    {
        Mail::fake();
        Log::spy();
        $ana = $this->ana();

        $this->deleteAs($ana, ['password' => 'senha-correta'])->assertStatus(200);

        Log::shouldHaveReceived('info')->withArgs(
            fn ($message, $context = []) => $message === 'Conta excluída' && $context === ['user_id' => $ana->id]
        )->once();
    }

    public function test_a_deactivated_account_gets_401(): void
    {
        $ana = $this->ana();
        $token = auth('api')->login($ana);
        $ana->forceFill(['deactivated_at' => now()])->save();
        $this->freshRequest();

        $this->withToken($token)->deleteJson('/api/user', ['password' => 'senha-correta'])->assertStatus(401);
        $this->assertFalse($ana->fresh()->isAnonymized());
    }

    public function test_a_second_deletion_with_the_same_token_is_401_and_sends_no_second_notice(): void
    {
        Mail::fake();
        $ana = $this->ana();
        $token = auth('api')->login($ana);

        $this->deleteAs($ana, ['password' => 'senha-correta'], $token)->assertStatus(200);
        $this->deleteAs($ana, ['password' => 'senha-correta'], $token)->assertStatus(401);

        Mail::assertSent(AccountDeletedMail::class, 1);
    }

    public function test_the_sixth_request_in_the_minute_is_429(): void
    {
        $ana = $this->ana();

        for ($i = 0; $i < 5; $i++) {
            $this->deleteAs($ana, ['password' => 'errada'])->assertStatus(422);
        }

        $this->deleteAs($ana, ['password' => 'senha-correta'])->assertStatus(429);
        $this->assertFalse($ana->fresh()->isAnonymized());
    }

    public function test_one_account_never_affects_another(): void
    {
        Mail::fake();
        $ana = $this->ana();
        $other = $this->ana();

        $this->deleteAs($ana, ['password' => 'senha-correta'])->assertStatus(200);

        $this->assertFalse($other->fresh()->isAnonymized());
        $this->assertSame('Ana Souza', $other->fresh()->name);
    }

    public function test_the_used_token_goes_to_the_blacklist(): void
    {
        Mail::fake();
        $ana = $this->ana();
        $token = auth('api')->login($ana);

        $this->deleteAs($ana, ['password' => 'senha-correta'], $token)->assertStatus(200);

        $this->assertFalse(app('tymon.jwt.auth')->setToken($token)->check(), 'o token deveria estar na blacklist');
    }

    public function test_the_service_run_twice_on_the_same_account_concludes_once(): void
    {
        Mail::fake();
        $ana = $this->ana();
        $service = app(\App\Services\AccountLifecycleService::class);

        $first = $service->anonymize($ana);
        $second = $service->anonymize($ana->fresh());

        $this->assertArrayNotHasKey('already_anonymized', $first);
        $this->assertTrue($second['already_anonymized']);
        Mail::assertSent(AccountDeletedMail::class, 1);
    }
}
