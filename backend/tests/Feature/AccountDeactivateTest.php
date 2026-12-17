<?php

namespace Tests\Feature;

use App\Mail\AccountDeactivatedMail;
use App\Models\ExpenseClassification;
use App\Models\PersonalExpense;
use App\Models\QuotaPrepayment;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * TASK-869 (feature 20261116-exclusao-de-conta, plan §3 e §4): `POST /api/user/deactivate`.
 */
class AccountDeactivateTest extends TestCase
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

    private function deactivate(User $user, array $payload, ?string $token = null)
    {
        $token ??= auth('api')->login($user);
        $this->freshRequest();

        return $this->withToken($token)->postJson('/api/user/deactivate', $payload);
    }

    private function userWithData(): User
    {
        $user = User::factory()->create(['password' => Hash::make('senha-correta')]);
        // Adiantamento em que ela é a devedora (grupo, despesa, parcela, vínculos) + "Meus gastos".
        QuotaPrepayment::factory()->create(['user_id' => $user->id]);
        PersonalExpense::factory()->count(2)->create(['user_id' => $user->id]);
        $expenseId = DB::table('ex_expenses')->value('id');
        ExpenseClassification::create(['user_id' => $user->id, 'expense_id' => $expenseId, 'category' => 'food']);

        return $user;
    }

    /** @return array<string, int> contagem de linhas de toda tabela do banco */
    private function counts(): array
    {
        $counts = [];
        foreach (DB::select('SHOW TABLES') as $row) {
            $table = array_values((array) $row)[0];
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }

    public function test_without_a_token_it_is_401(): void
    {
        $this->postJson('/api/user/deactivate', ['password' => 'x'])->assertStatus(401);
    }

    public function test_a_wrong_confirmation_is_422_and_changes_nothing(): void
    {
        Mail::fake();
        $user = $this->userWithData();
        $before = $this->counts();

        $this->deactivate($user, ['password' => 'errada'])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->assertNull($user->fresh()->deactivated_at);
        $this->assertSame($before, $this->counts());
        Mail::assertNothingSent();
    }

    public function test_the_right_confirmation_deactivates_and_sends_one_notice_to_the_account_email(): void
    {
        Mail::fake();
        $user = $this->userWithData();

        $this->deactivate($user, ['password' => 'senha-correta'])
            ->assertStatus(200)
            ->assertJsonPath('message', 'Conta desativada.');

        $this->assertNotNull($user->fresh()->deactivated_at);
        Mail::assertSent(AccountDeactivatedMail::class, 1);
        Mail::assertSent(AccountDeactivatedMail::class, fn ($mail) => $mail->hasTo($user->email));
    }

    public function test_the_token_used_is_dead_afterwards(): void
    {
        Mail::fake();
        $user = User::factory()->create(['password' => Hash::make('senha-correta')]);
        $token = auth('api')->login($user);

        $this->deactivate($user, ['password' => 'senha-correta'], $token)->assertStatus(200);

        $this->assertFalse(app('tymon.jwt.auth')->setToken($token)->check(), 'o token deveria estar na blacklist');
        $this->freshRequest();
        $this->withToken($token)->getJson('/api/me')->assertStatus(401);
    }

    public function test_nothing_in_the_database_is_removed_and_the_account_stays_a_member(): void
    {
        Mail::fake();
        $user = $this->userWithData();
        $before = $this->counts();
        $groupsBefore = DB::table('ex_groups_members')->where('user_id', $user->id)->count();
        $this->assertGreaterThan(0, $groupsBefore);

        $this->deactivate($user, ['password' => 'senha-correta'])->assertStatus(200);

        $this->assertSame($before, $this->counts());
        $this->assertSame($groupsBefore, DB::table('ex_groups_members')->where('user_id', $user->id)->count());
        $this->assertSame(2, PersonalExpense::where('user_id', $user->id)->count());
        $this->assertSame(1, ExpenseClassification::where('user_id', $user->id)->count());
        $this->assertSame(1, QuotaPrepayment::where('user_id', $user->id)->count());
    }

    public function test_a_failed_notice_is_logged_without_email_or_name_and_does_not_undo_the_deactivation(): void
    {
        $user = User::factory()->create(['password' => Hash::make('senha-correta')]);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp caiu para '.$user->email));
        Log::spy();

        $this->deactivate($user, ['password' => 'senha-correta'])->assertStatus(200);

        $this->assertNotNull($user->fresh()->deactivated_at);
        Log::shouldHaveReceived('error')->withArgs(function ($message, $context = []) use ($user) {
            $flat = $message.json_encode($context);

            return str_contains($message, 'aviso')
                && ($context['user_id'] ?? null) === $user->id
                && ! str_contains($flat, $user->email)
                && ! str_contains($flat, $user->name);
        })->once();
    }

    public function test_the_log_carries_only_the_user_id(): void
    {
        Mail::fake();
        $user = User::factory()->create(['password' => Hash::make('senha-correta')]);
        Log::spy();

        $this->deactivate($user, ['password' => 'senha-correta'])->assertStatus(200);

        Log::shouldHaveReceived('info')->withArgs(
            fn ($message, $context = []) => $message === 'Conta desativada'
                && array_keys($context) === ['user_id']
                && $context['user_id'] === $user->id
        )->once();
    }

    public function test_an_account_without_password_confirms_with_its_email(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $user->forceFill(['password' => null])->save();

        $this->deactivate($user->fresh(), ['email' => strtoupper($user->email)])->assertStatus(200);

        $this->assertNotNull($user->fresh()->deactivated_at);
    }

    public function test_the_sixth_request_in_the_minute_is_429(): void
    {
        $user = User::factory()->create(['password' => Hash::make('senha-correta')]);

        for ($i = 0; $i < 5; $i++) {
            $this->deactivate($user, ['password' => 'errada'])->assertStatus(422);
        }

        $this->deactivate($user, ['password' => 'senha-correta'])->assertStatus(429);
        $this->assertNull($user->fresh()->deactivated_at);
    }
}
