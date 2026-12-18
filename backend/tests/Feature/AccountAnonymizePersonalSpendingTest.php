<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseClassification;
use App\Models\Group;
use App\Models\PersonalExpense;
use App\Models\QuotaPrepayment;
use App\Models\User;
use App\Services\AccountLifecycleService;
use App\Services\PersonalSpendingPurger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use RuntimeException;
use Tests\TestCase;

/**
 * TASK-889 (feature 20261116-exclusao-de-conta, plan C7, R17, D9-A): o `anonymize` apaga "Meus gastos" da conta
 * (lançamentos privados e classificações) na mesma transação da exclusão e mantém o adiantamento.
 */
class AccountAnonymizePersonalSpendingTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

    private Expense $expense;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->create();
        $this->bruno = User::factory()->create();

        $group = Group::create(['name' => 'Casa', 'created_by' => $this->bruno->id]);
        $group->members()->attach([$this->ana->id, $this->bruno->id]);
        $this->expense = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-12-03', 'description' => 'Mercado',
            'expense_type' => 'IN_CASH', 'installments' => 1, 'total_value' => 200, 'group_id' => $group->id,
            'user_creator_id' => $this->bruno->id, 'user_payer_id' => $this->bruno->id, 'deleted' => false,
        ]);
        $this->expense->payers()->sync([$this->ana->id, $this->bruno->id]);

        foreach ([$this->ana, $this->bruno] as $user) {
            PersonalExpense::factory()->count(2)->create(['user_id' => $user->id]);
            PersonalExpense::factory()->create(['user_id' => $user->id, 'deleted' => true]);
            ExpenseClassification::create(['user_id' => $user->id, 'expense_id' => $this->expense->id, 'category' => 'food']);
        }
    }

    private function mine(User $user): array
    {
        return [
            'personal_expenses' => PersonalExpense::where('user_id', $user->id)->count(),
            'classifications' => ExpenseClassification::where('user_id', $user->id)->count(),
        ];
    }

    public function test_deletes_her_personal_spending_and_reports_what_it_deleted(): void
    {
        $report = app(AccountLifecycleService::class)->anonymize($this->ana);

        $this->assertSame(['personal_expenses' => 0, 'classifications' => 0], $this->mine($this->ana));
        $this->assertSame(3, $report['counts']['personal_expenses']);
        $this->assertSame(1, $report['counts']['classifications']);
    }

    public function test_another_persons_personal_spending_is_untouched(): void
    {
        app(AccountLifecycleService::class)->anonymize($this->ana);

        $this->assertSame(['personal_expenses' => 3, 'classifications' => 1], $this->mine($this->bruno));
    }

    public function test_the_prepayment_is_kept_as_it_was(): void
    {
        $prepayment = QuotaPrepayment::factory()->create(['user_id' => $this->ana->id, 'proof_path' => 'comprovantes/9/x.jpg', 'note' => 'obs']);
        $before = $prepayment->fresh()->only(['id', 'amount', 'proof_path', 'note', 'user_id']);

        app(AccountLifecycleService::class)->anonymize($this->ana);

        $this->assertSame($before, $prepayment->fresh()->only(['id', 'amount', 'proof_path', 'note', 'user_id']));
    }

    public function test_dry_run_and_deactivation_do_not_delete_personal_spending(): void
    {
        app(AccountLifecycleService::class)->anonymize($this->ana, dryRun: true);
        $this->assertSame(['personal_expenses' => 3, 'classifications' => 1], $this->mine($this->ana));

        app(AccountLifecycleService::class)->deactivate($this->ana);
        $this->assertSame(['personal_expenses' => 3, 'classifications' => 1], $this->mine($this->ana));
    }

    public function test_a_failure_after_the_purger_rolls_everything_back(): void
    {
        $this->app->instance(PersonalSpendingPurger::class, new class extends PersonalSpendingPurger
        {
            public function forUser(int $userId): array
            {
                parent::forUser($userId);

                throw new RuntimeException('falha forcada depois do purger');
            }
        });

        try {
            app(AccountLifecycleService::class)->anonymize($this->ana);
            $this->fail('A falha forçada deveria subir.');
        } catch (RuntimeException) {
            // esperado
        }

        $this->assertSame(['personal_expenses' => 3, 'classifications' => 1], $this->mine($this->ana));
        $this->assertTrue(Group::find($this->expense->group_id)->members()->where('ex_users.id', $this->ana->id)->exists());
    }

    public function test_blocking_deletes_no_personal_spending(): void
    {
        $this->expense->update(['user_creator_id' => $this->ana->id, 'user_payer_id' => $this->ana->id]);
        $this->expense->quotas()->create(['date_expected' => '2026-12-10', 'number' => 1, 'paid' => false, 'value_quota' => 100]);

        $report = app(AccountLifecycleService::class)->anonymize($this->ana);

        $this->assertNotEmpty($report['blocking']);
        $this->assertSame(['personal_expenses' => 3, 'classifications' => 1], $this->mine($this->ana));
    }
}
