<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\User;
use App\Support\DeletionLedger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * TASK-1036 (feature 20261225-politica-backup-banco-producao, plan §3.2, R8, CA-6): `account:reapply-deletions`
 * refaz a exclusão das contas do registro que o banco restaurado ainda mostra como ativas.
 */
class ReapplyDeletionsCommandTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
    }

    private function ledger(int ...$ids): void
    {
        Storage::disk('local')->put(DeletionLedger::PATH, implode("\n", array_map(
            fn (int $id) => json_encode(['user_id' => $id, 'at' => '2026-12-25T10:00:00Z']),
            $ids,
        ))."\n");
    }

    private function blocked(User $ana): void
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
    }

    public function test_it_reapplies_the_deletion_of_accounts_the_restored_database_shows_as_active(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Quuxlinda', 'email' => 'ana.quux@restaurada.example']);
        $this->ledger($ana->id);

        $this->artisan('account:reapply-deletions')
            ->expectsOutputToContain('1 reaplicada(s)')
            ->doesntExpectOutputToContain('Quuxlinda')
            ->doesntExpectOutputToContain('restaurada.example')
            ->assertExitCode(0);

        $this->assertTrue($ana->fresh()->isAnonymized());
        $this->assertNotSame('ana.quux@restaurada.example', $ana->fresh()->email);
    }

    public function test_it_does_not_email_the_person_again_nor_rewrite_the_ledger(): void
    {
        $ana = User::factory()->create();
        $this->ledger($ana->id);
        $before = Storage::disk('local')->get(DeletionLedger::PATH);

        $this->artisan('account:reapply-deletions')->assertExitCode(0);

        Mail::assertNothingSent();
        $this->assertSame($before, Storage::disk('local')->get(DeletionLedger::PATH));
    }

    public function test_dry_run_changes_nothing(): void
    {
        $ana = User::factory()->create();
        $this->ledger($ana->id);

        $this->artisan('account:reapply-deletions', ['--dry-run' => true])
            ->expectsOutputToContain('1 reaplicada(s)')
            ->expectsOutputToContain('Nada foi gravado')
            ->assertExitCode(0);

        $this->assertFalse($ana->fresh()->isAnonymized());
    }

    public function test_running_twice_gives_the_same_result(): void
    {
        $ana = User::factory()->create();
        $this->ledger($ana->id);

        $this->artisan('account:reapply-deletions')->assertExitCode(0);
        $this->artisan('account:reapply-deletions')
            ->expectsOutputToContain('0 reaplicada(s), 1 já excluída(s)')
            ->assertExitCode(0);
    }

    public function test_an_id_missing_from_the_restored_database_is_skipped(): void
    {
        $this->ledger(99999999);

        $this->artisan('account:reapply-deletions')
            ->expectsOutputToContain('1 ausente(s) no banco')
            ->assertExitCode(0);
    }

    public function test_a_blocked_account_exits_nonzero_lists_only_ids_and_does_not_stop_the_others(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Quuxlinda']);
        $this->blocked($ana);
        $carla = User::factory()->create();
        $this->ledger($ana->id, $carla->id);

        $this->artisan('account:reapply-deletions')
            ->expectsOutputToContain('group_id=')
            ->expectsOutputToContain('1 reaplicada(s), 0 já excluída(s), 0 ausente(s) no banco, 1 bloqueada(s)')
            ->doesntExpectOutputToContain('Aluguel secreto')
            ->doesntExpectOutputToContain('Casa da Quux')
            ->doesntExpectOutputToContain('Quuxlinda')
            ->assertExitCode(1);

        $this->assertFalse($ana->fresh()->isAnonymized());
        $this->assertTrue($carla->fresh()->isAnonymized());
    }

    public function test_a_missing_or_empty_ledger_exits_zero_with_a_message(): void
    {
        $this->artisan('account:reapply-deletions')
            ->expectsOutputToContain('nada a reaplicar')
            ->assertExitCode(0);
    }

    public function test_a_malformed_line_is_ignored_without_stopping_the_others(): void
    {
        $ana = User::factory()->create();
        Storage::disk('local')->put(DeletionLedger::PATH, "lixo\n".json_encode(['user_id' => $ana->id, 'at' => 'x'])."\n");

        $this->artisan('account:reapply-deletions')
            ->expectsOutputToContain('1 reaplicada(s), 0 já excluída(s), 0 ausente(s) no banco, 0 bloqueada(s), 1 linha(s) ignorada(s)')
            ->assertExitCode(0);

        $this->assertTrue($ana->fresh()->isAnonymized());
    }
}
