<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\Notification;
use App\Models\PersonalExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * TASK-881 (feature 20261116-exclusao-de-conta, plan §7, R14, CA-15, CA-31, CA-36): `account:delete {email}
 * {--dry-run}`, o caminho do operador para atender o pedido de exclusão feito fora do app.
 */
class DeleteAccountCommandTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function ana(): User
    {
        return User::factory()->create(['name' => 'Ana Quuxlinda', 'email' => 'ana.quux@operador.example']);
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

    private function blocked(User $ana): Group
    {
        $bruno = User::factory()->create();
        $group = Group::create(['name' => 'Casa da Quux', 'created_by' => $bruno->id]);
        $group->members()->attach([$ana->id, $bruno->id]);
        $expense = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-12-03', 'description' => 'Aluguel secreto',
            'expense_type' => 'IN_CASH', 'installments' => 1, 'total_value' => 100, 'group_id' => $group->id,
            'user_creator_id' => $ana->id, 'user_payer_id' => $ana->id, 'deleted' => false,
        ]);
        $expense->payers()->sync([$ana->id, $bruno->id]);
        $expense->quotas()->create(['date_expected' => '2026-12-10', 'number' => 1, 'paid' => false, 'value_quota' => 50]);

        return $group;
    }

    public function test_dry_run_prints_counts_per_table_and_writes_nothing(): void
    {
        $ana = $this->ana();
        PersonalExpense::factory()->count(2)->create(['user_id' => $ana->id]);
        Notification::create(['user_id' => $ana->id, 'type' => 'x', 'data' => []]);
        $before = $this->counts();

        $this->artisan('account:delete', ['email' => $ana->email, '--dry-run' => true])
            ->expectsOutputToContain('personal_expenses: 2')
            ->expectsOutputToContain('notifications: 1')
            ->assertExitCode(0);

        $this->assertSame($before, $this->counts());
        $this->assertFalse($ana->fresh()->isAnonymized());
    }

    public function test_it_deletes_an_active_account(): void
    {
        $ana = $this->ana();

        $this->artisan('account:delete', ['email' => $ana->email])->assertExitCode(0);

        $this->assertTrue($ana->fresh()->isAnonymized());
    }

    public function test_it_deletes_a_deactivated_account_too(): void
    {
        $ana = $this->ana();
        $ana->forceFill(['deactivated_at' => now()->subDay()])->save();

        $this->artisan('account:delete', ['email' => $ana->email])->assertExitCode(0);

        $this->assertTrue($ana->fresh()->isAnonymized());
    }

    public function test_blocking_exits_nonzero_prints_only_ids_and_changes_nothing(): void
    {
        $ana = $this->ana();
        $group = $this->blocked($ana);
        $before = $this->counts();
        $email = $ana->email;

        $this->artisan('account:delete', ['email' => $email])
            ->expectsOutputToContain('group_id='.$group->id)
            ->doesntExpectOutputToContain('Aluguel secreto')
            ->doesntExpectOutputToContain('Casa da Quux')
            ->doesntExpectOutputToContain('Quux')
            ->doesntExpectOutputToContain($email)
            ->assertExitCode(1);

        $this->assertSame($before, $this->counts());
        $this->assertFalse($ana->fresh()->isAnonymized());
    }

    public function test_dry_run_with_blocking_also_exits_nonzero_without_writing(): void
    {
        $ana = $this->ana();
        $this->blocked($ana);
        $before = $this->counts();

        $this->artisan('account:delete', ['email' => $ana->email, '--dry-run' => true])->assertExitCode(1);

        $this->assertSame($before, $this->counts());
    }

    public function test_an_unknown_email_exits_nonzero_without_echoing_it(): void
    {
        $this->artisan('account:delete', ['email' => 'ninguem@operador.example'])
            ->doesntExpectOutputToContain('ninguem@operador.example')
            ->assertExitCode(1);
    }

    public function test_an_already_deleted_account_says_nothing_to_do(): void
    {
        $ana = $this->ana();
        $this->artisan('account:delete', ['email' => $ana->email])->assertExitCode(0);
        $deletedEmail = $ana->fresh()->email;

        $this->artisan('account:delete', ['email' => $deletedEmail])
            ->expectsOutputToContain('nada a fazer')
            ->assertExitCode(0);
    }

    public function test_the_output_and_the_log_never_carry_name_or_email(): void
    {
        Log::spy();
        $ana = $this->ana();
        $email = $ana->email;

        $this->artisan('account:delete', ['email' => $email])
            ->doesntExpectOutputToContain('Ana Quuxlinda')
            ->doesntExpectOutputToContain($email)
            ->assertExitCode(0);

        Log::shouldHaveReceived('info')->with('Conta excluída', ['user_id' => $ana->id])->once();
    }
}
