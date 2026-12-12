<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseClassification;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * TASK-767 (feature 20261211-categoria-sugerida-da-despesa, plan §1): `ex_expense_classifications.category`
 * aceita nulo ("em branco de propósito") e o `down()` apaga só as linhas em branco.
 *
 * **Sem `DatabaseTransactions`, de propósito:** o teste altera a coluna (DDL fecha a transação no MySQL).
 * As linhas criadas aqui são apagadas no `finally`, e a coluna volta ao estado nulo.
 */
class ExpenseClassificationNullableMigrationTest extends TestCase
{
    private const FILE = '2026_12_12_000001_make_category_nullable_on_ex_expense_classifications_table.php';

    private function migration(): Migration
    {
        return require database_path('migrations/'.self::FILE);
    }

    private function categoryIsNullable(): bool
    {
        return (bool) collect(Schema::getColumns('ex_expense_classifications'))->firstWhere('name', 'category')['nullable'];
    }

    /**
     * @return array{0: User, 1: Expense, 2: Expense}
     */
    private function makeExpenses(): array
    {
        $user = User::factory()->create();
        $group = Group::create(['name' => 'Casa', 'created_by' => $user->id]);
        $make = fn (string $description) => Expense::create([
            'create_date' => now(),
            'date_payment' => '2026-12-03',
            'description' => $description,
            'expense_type' => 'IN_CASH',
            'installments' => 1,
            'total_value' => 10,
            'group_id' => $group->id,
            'user_creator_id' => $user->id,
            'user_payer_id' => $user->id,
            'deleted' => false,
        ]);

        return [$user, $make('A'), $make('B')];
    }

    /** Apaga o que o teste criou, na ordem das chaves estrangeiras (sem transação, nada é desfeito sozinho). */
    private function cleanUp(User $user): void
    {
        $groupIds = Group::where('created_by', $user->id)->pluck('id');
        $expenseIds = Expense::whereIn('group_id', $groupIds)->pluck('id');

        ExpenseClassification::whereIn('expense_id', $expenseIds)->delete();
        Expense::whereIn('id', $expenseIds)->delete();
        Group::whereIn('id', $groupIds)->delete();
        $user->delete();
    }

    public function test_the_column_accepts_null_after_the_migration(): void
    {
        $this->assertTrue($this->categoryIsNullable());

        [$user, $expense] = $this->makeExpenses();

        try {
            ExpenseClassification::create(['user_id' => $user->id, 'expense_id' => $expense->id, 'category' => null]);

            $this->assertNull(ExpenseClassification::where('expense_id', $expense->id)->firstOrFail()->category);
        } finally {
            $this->cleanUp($user);
        }
    }

    public function test_down_drops_only_the_blank_rows_and_restores_not_null_and_up_reapplies(): void
    {
        [$user, $kept, $blank] = $this->makeExpenses();

        try {
            ExpenseClassification::create(['user_id' => $user->id, 'expense_id' => $kept->id, 'category' => 'food']);
            ExpenseClassification::create(['user_id' => $user->id, 'expense_id' => $blank->id, 'category' => null]);

            $this->migration()->down();

            $this->assertFalse($this->categoryIsNullable());
            $this->assertSame(['food'], ExpenseClassification::where('user_id', $user->id)->pluck('category')->all());
        } finally {
            $this->migration()->up();
            $this->cleanUp($user);
        }

        $this->assertTrue($this->categoryIsNullable());
    }
}
