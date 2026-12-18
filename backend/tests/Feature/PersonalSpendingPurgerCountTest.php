<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseClassification;
use App\Models\Group;
use App\Models\PersonalExpense;
use App\Models\User;
use App\Services\PersonalSpendingPurger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * TASK-885 (feature 20261116-exclusao-de-conta, plan C7): `PersonalSpendingPurger::countForUser` conta o que
 * `forUser` apagaria, sem apagar. É o que o dry-run da exclusão usa.
 */
class PersonalSpendingPurgerCountTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = User::factory()->create();
        $this->bruno = User::factory()->create();

        $group = Group::create(['name' => 'Casa', 'created_by' => $this->ana->id]);
        $group->members()->attach([$this->ana->id, $this->bruno->id]);
        $expense = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-12-03', 'description' => 'Mercado',
            'expense_type' => 'IN_CASH', 'installments' => 1, 'total_value' => 200, 'group_id' => $group->id,
            'user_creator_id' => $this->ana->id, 'user_payer_id' => $this->ana->id, 'deleted' => false,
        ]);
        $expense->payers()->sync([$this->ana->id, $this->bruno->id]);

        foreach ([$this->ana, $this->bruno] as $user) {
            PersonalExpense::factory()->count(2)->create(['user_id' => $user->id]);
            PersonalExpense::factory()->create(['user_id' => $user->id, 'deleted' => true]);
            ExpenseClassification::create(['user_id' => $user->id, 'expense_id' => $expense->id, 'category' => 'food']);
        }
    }

    public function test_it_counts_with_the_same_keys_as_for_user_including_logically_deleted_rows(): void
    {
        $counts = app(PersonalSpendingPurger::class)->countForUser($this->ana->id);

        $this->assertSame(['personal_expenses' => 3, 'classifications' => 1], $counts);
    }

    public function test_it_deletes_nothing(): void
    {
        $before = [PersonalExpense::count(), ExpenseClassification::count()];

        app(PersonalSpendingPurger::class)->countForUser($this->ana->id);

        $this->assertSame($before, [PersonalExpense::count(), ExpenseClassification::count()]);
        $this->assertSame(3, PersonalExpense::where('user_id', $this->ana->id)->count());
    }

    public function test_it_matches_what_for_user_then_deletes(): void
    {
        $purger = app(PersonalSpendingPurger::class);

        $counted = $purger->countForUser($this->ana->id);
        $deleted = $purger->forUser($this->ana->id);

        $this->assertSame($deleted, $counted);
        $this->assertSame(['personal_expenses' => 0, 'classifications' => 0], $purger->countForUser($this->ana->id));
    }

    public function test_a_user_without_data_gets_zeros_and_the_others_are_untouched(): void
    {
        $stranger = User::factory()->create();

        $this->assertSame(
            ['personal_expenses' => 0, 'classifications' => 0],
            app(PersonalSpendingPurger::class)->countForUser($stranger->id)
        );
        $this->assertSame(6, PersonalExpense::count());
        $this->assertSame(2, ExpenseClassification::count());
    }

    public function test_it_does_not_open_a_transaction(): void
    {
        $levelBefore = DB::transactionLevel();
        $statements = [];
        DB::listen(function ($query) use (&$statements) {
            $statements[] = strtolower($query->sql);
        });

        app(PersonalSpendingPurger::class)->countForUser($this->ana->id);

        $this->assertSame($levelBefore, DB::transactionLevel());
        $this->assertSame([], array_filter($statements, fn ($sql) => ! str_starts_with($sql, 'select')));
    }
}
