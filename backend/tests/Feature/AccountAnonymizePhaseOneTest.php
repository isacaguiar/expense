<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseClassification;
use App\Models\Group;
use App\Models\PersonalExpense;
use App\Models\User;
use App\Services\AccountLifecycleService;
use App\Services\MemberExitBlockers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * TASK-886 (feature 20261116-exclusao-de-conta, plan §3): fase 1 do `anonymize` (levantar bloqueios nos
 * grupos, travando em ordem crescente) e o `dry-run`, que lê sem travar e sem gravar.
 */
class AccountAnonymizePhaseOneTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->create();
        $this->bruno = User::factory()->create();
    }

    private function group(string $name, array $members): Group
    {
        $group = Group::create(['name' => $name, 'created_by' => $this->bruno->id]);
        $group->members()->attach($members);

        return $group;
    }

    /** Despesa em que a Ana é a credora e o Bruno deve uma parcela aberta: bloqueia a saída (creditor_open_quotas). */
    private function blockingExpense(Group $group, string $description): Expense
    {
        $expense = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-12-03', 'description' => $description,
            'expense_type' => 'IN_CASH', 'installments' => 1, 'total_value' => 100, 'group_id' => $group->id,
            'user_creator_id' => $this->ana->id, 'user_payer_id' => $this->ana->id, 'deleted' => false,
        ]);
        $expense->payers()->sync([$this->ana->id, $this->bruno->id]);
        $expense->quotas()->create(['date_expected' => '2026-12-10', 'number' => 1, 'paid' => false, 'value_quota' => 50]);

        return $expense;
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

    /** @return list<string> */
    private function queriesOf(callable $action): array
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = ['sql' => strtolower($query->sql), 'bindings' => $query->bindings];
        });
        $action();

        return $queries;
    }

    public function test_dry_run_reports_counts_and_blocking_without_writing_or_locking(): void
    {
        $g = $this->group('Casa', [$this->ana->id, $this->bruno->id]);
        $expense = $this->blockingExpense($g, 'Mercado');
        PersonalExpense::factory()->count(2)->create(['user_id' => $this->ana->id]);
        PersonalExpense::factory()->create(['user_id' => $this->ana->id, 'deleted' => true]);
        ExpenseClassification::create(['user_id' => $this->ana->id, 'expense_id' => $expense->id, 'category' => 'food']);
        $before = $this->counts();

        $report = null;
        $queries = $this->queriesOf(function () use (&$report) {
            $report = app(AccountLifecycleService::class)->anonymize($this->ana, dryRun: true);
        });

        $this->assertSame($before, $this->counts());
        $this->assertSame([], array_filter($queries, fn ($q) => str_contains($q['sql'], 'for update')));
        $this->assertSame(1, $report['groups_count']);
        $this->assertSame(
            [['group_id' => $g->id, 'group_name' => 'Casa', 'expense_id' => $expense->id, 'description' => 'Mercado', 'reason' => MemberExitBlockers::CREDITOR_OPEN_QUOTAS]],
            $report['blocking']
        );
        $this->assertSame(3, $report['counts']['personal_expenses']);
        $this->assertSame(1, $report['counts']['classifications']);
    }

    public function test_dry_run_with_nothing_blocking_returns_an_empty_list(): void
    {
        $this->group('Casa', [$this->ana->id, $this->bruno->id]);

        $report = app(AccountLifecycleService::class)->anonymize($this->ana, dryRun: true);

        $this->assertSame([], $report['blocking']);
        $this->assertSame(1, $report['groups_count']);
    }

    public function test_phase_one_locks_her_groups_in_ascending_id_order(): void
    {
        // Cria 3 grupos e liga a Ana em ordem inversa, para que a ordem do pivô não coincida com a dos ids.
        $g1 = $this->group('A', []);
        $g2 = $this->group('B', []);
        $g3 = $this->group('C', []);
        foreach ([$g3, $g1, $g2] as $g) {
            $g->members()->attach([$this->ana->id, $this->bruno->id]);
        }

        $queries = $this->queriesOf(fn () => app(AccountLifecycleService::class)->anonymize($this->ana));

        $locked = collect($queries)
            ->filter(fn ($q) => str_contains($q['sql'], 'from `ex_groups`') && str_contains($q['sql'], 'for update'))
            ->map(fn ($q) => (int) $q['bindings'][0])
            ->values()
            ->all();

        $this->assertSame([$g1->id, $g2->id, $g3->id], $locked);
    }

    public function test_a_blocker_in_any_group_returns_the_full_list_and_changes_nothing(): void
    {
        $g1 = $this->group('Casa', [$this->ana->id, $this->bruno->id]);
        $g2 = $this->group('Viagem', [$this->ana->id, $this->bruno->id]);
        $free = $this->group('Livre', [$this->ana->id, $this->bruno->id]);
        $e1 = $this->blockingExpense($g1, 'Mercado');
        $e2 = $this->blockingExpense($g2, 'Hotel');
        $before = $this->counts();
        $anaBefore = $this->ana->fresh()->getAttributes();

        $report = app(AccountLifecycleService::class)->anonymize($this->ana);

        $this->assertSame([$g1->id, $g2->id], array_column($report['blocking'], 'group_id'));
        $this->assertSame([$e1->id, $e2->id], array_column($report['blocking'], 'expense_id'));
        $this->assertSame(['Casa', 'Viagem'], array_column($report['blocking'], 'group_name'));
        $this->assertSame(3, $report['groups_count']);
        $this->assertSame($before, $this->counts());
        $this->assertSame($anaBefore, $this->ana->fresh()->getAttributes());
        $this->assertTrue($free->members()->where('user_id', $this->ana->id)->exists());
    }

    public function test_without_a_blocker_phase_one_returns_an_empty_list(): void
    {
        $this->group('Casa', [$this->ana->id, $this->bruno->id]);

        $report = app(AccountLifecycleService::class)->anonymize($this->ana);

        $this->assertSame([], $report['blocking']);
    }

    public function test_groups_she_is_not_in_or_that_are_deleted_are_neither_locked_nor_counted(): void
    {
        $mine = $this->group('Minha', [$this->ana->id, $this->bruno->id]);
        $this->group('Dos outros', [$this->bruno->id]);
        $gone = $this->group('Excluído', [$this->ana->id, $this->bruno->id]);
        $gone->update(['deleted' => true]);
        $this->blockingExpense($gone, 'Antiga');

        $queries = $this->queriesOf(function () use (&$report) {
            $report = app(AccountLifecycleService::class)->anonymize($this->ana);
        });

        $locked = collect($queries)
            ->filter(fn ($q) => str_contains($q['sql'], 'from `ex_groups`') && str_contains($q['sql'], 'for update'))
            ->map(fn ($q) => (int) $q['bindings'][0])->values()->all();
        $this->assertSame([$mine->id], $locked);
        $this->assertSame(1, $report['groups_count']);
        $this->assertSame([], $report['blocking']);
    }
}
