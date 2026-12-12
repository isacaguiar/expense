<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * TASK-766 (feature 20261211-categoria-sugerida-da-despesa, plan §1): a coluna `ex_expenses.suggested_category`
 * existe, é nula por padrão e o model a grava e a relê.
 */
class ExpenseSuggestedCategoryColumnTest extends TestCase
{
    use DatabaseTransactions;

    private function expense(array $extra = []): Expense
    {
        $user = User::factory()->create();
        $group = Group::create(['name' => 'Casa', 'created_by' => $user->id]);

        return Expense::create(array_merge([
            'create_date' => now(),
            'date_payment' => '2026-12-03',
            'description' => 'Mercado',
            'expense_type' => 'IN_CASH',
            'installments' => 1,
            'total_value' => 200,
            'group_id' => $group->id,
            'user_creator_id' => $user->id,
            'user_payer_id' => $user->id,
            'deleted' => false,
        ], $extra));
    }

    public function test_the_column_exists_and_is_nullable(): void
    {
        $this->assertTrue(Schema::hasColumn('ex_expenses', 'suggested_category'));

        $column = collect(Schema::getColumns('ex_expenses'))->firstWhere('name', 'suggested_category');
        $this->assertTrue($column['nullable']);
        $this->assertNull($column['default']);
    }

    public function test_an_expense_without_a_suggestion_keeps_null(): void
    {
        $this->assertNull($this->expense()->fresh()->suggested_category);
    }

    public function test_the_model_saves_and_reads_the_suggested_category(): void
    {
        $expense = $this->expense(['suggested_category' => 'food']);

        $this->assertSame('food', $expense->fresh()->suggested_category);
    }
}
