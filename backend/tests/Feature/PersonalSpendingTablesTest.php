<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseClassification;
use App\Models\Group;
use App\Models\PersonalExpense;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * As tabelas de "Meus gastos" (feature 20261206-controle-de-gastos-pessoais, plan §3.1, TASK-708):
 * `ex_personal_expenses` e `ex_expense_classifications`, com a unicidade por (usuário, despesa) e a cascata
 * que serve de rede de segurança para a exclusão de conta.
 */
class PersonalSpendingTablesTest extends TestCase
{
    use DatabaseTransactions;

    private function expenseFor(User $creator): Expense
    {
        $group = Group::create(['name' => 'Casa', 'created_by' => $creator->id]);
        $group->members()->attach($creator->id);

        return Expense::create([
            'create_date' => now(),
            'date_payment' => '2026-12-05',
            'description' => 'Mercado',
            'expense_type' => 'IN_CASH',
            'installments' => 1,
            'total_value' => 100,
            'group_id' => $group->id,
            'user_creator_id' => $creator->id,
            'user_payer_id' => $creator->id,
            'deleted' => false,
        ]);
    }

    public function test_both_tables_exist_with_their_named_indexes(): void
    {
        $this->assertTrue(Schema::hasTable('ex_personal_expenses'));
        $this->assertTrue(Schema::hasTable('ex_expense_classifications'));

        $this->assertTrue(Schema::hasIndex('ex_personal_expenses', 'personal_expenses_user_date_index'));
        $this->assertTrue(Schema::hasIndex('ex_expense_classifications', 'expense_classifications_user_expense_unique'));
    }

    public function test_factory_creates_a_valid_personal_expense(): void
    {
        $expense = PersonalExpense::factory()->create();

        $fresh = PersonalExpense::findOrFail($expense->id);

        $this->assertSame('Lançamento de teste', $fresh->description);
        $this->assertSame('2026-12-05', $fresh->date->toDateString());
        $this->assertSame('50.00', $fresh->amount);
        $this->assertNull($fresh->category);
        $this->assertFalse($fresh->deleted);
        $this->assertNotNull($fresh->user);
    }

    public function test_type_columns_default_to_a_single_cash_expense(): void
    {
        foreach (['expense_type', 'installments', 'recurrence_ends_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('ex_personal_expenses', $column), $column);
        }

        // Linha gravada como antes da migration, sem as colunas novas: vale como À Vista.
        $id = DB::table('ex_personal_expenses')->insertGetId([
            'user_id' => User::factory()->create()->id,
            'description' => 'Antigo',
            'date' => '2026-12-05',
            'amount' => 10,
            'deleted' => false,
        ]);

        $fresh = PersonalExpense::findOrFail($id);

        $this->assertSame('IN_CASH', $fresh->expense_type);
        $this->assertSame(1, $fresh->installments);
        $this->assertNull($fresh->recurrence_ends_at);
    }

    public function test_factory_states_build_installment_and_fixed_expenses(): void
    {
        $installments = PersonalExpense::factory()->installments(6)->create();
        $fixed = PersonalExpense::factory()->fixed()->create(['recurrence_ends_at' => '2027-03-01']);

        $this->assertSame('IN_INSTALLMENTS', $installments->fresh()->expense_type);
        $this->assertSame(6, $installments->fresh()->installments);
        $this->assertSame('FIXED', $fixed->fresh()->expense_type);
        $this->assertSame(1, $fixed->fresh()->installments);
        $this->assertSame('2027-03-01', $fixed->fresh()->recurrence_ends_at->toDateString());
    }

    public function test_classification_is_unique_per_user_and_expense(): void
    {
        $ana = User::factory()->create();
        $bruno = User::factory()->create();
        $expense = $this->expenseFor($ana);

        ExpenseClassification::create(['user_id' => $ana->id, 'expense_id' => $expense->id, 'category' => 'food']);
        // Outro usuário classifica a mesma despesa de outro jeito: permitido, cada um tem a sua linha.
        ExpenseClassification::create(['user_id' => $bruno->id, 'expense_id' => $expense->id, 'category' => 'leisure']);

        $this->assertSame(2, ExpenseClassification::where('expense_id', $expense->id)->count());

        $this->expectException(QueryException::class);
        ExpenseClassification::create(['user_id' => $ana->id, 'expense_id' => $expense->id, 'category' => 'other']);
    }

    public function test_deleting_the_user_cascades_only_to_their_rows(): void
    {
        $ana = User::factory()->create();
        $bruno = User::factory()->create();
        // A despesa é de um terceiro: `ex_expenses.user_creator_id` não tem cascata, e a exclusão de quem
        // criou despesa é assunto do item 072, não destas tabelas.
        $expense = $this->expenseFor(User::factory()->create());

        PersonalExpense::factory()->create(['user_id' => $ana->id]);
        PersonalExpense::factory()->create(['user_id' => $bruno->id]);
        ExpenseClassification::create(['user_id' => $ana->id, 'expense_id' => $expense->id, 'category' => 'food']);
        ExpenseClassification::create(['user_id' => $bruno->id, 'expense_id' => $expense->id, 'category' => 'leisure']);

        $ana->delete();

        $this->assertSame(0, PersonalExpense::where('user_id', $ana->id)->count());
        $this->assertSame(0, ExpenseClassification::where('user_id', $ana->id)->count());
        $this->assertSame(1, PersonalExpense::where('user_id', $bruno->id)->count());
        $this->assertSame(1, ExpenseClassification::where('user_id', $bruno->id)->count());
    }

    public function test_deleting_the_expense_cascades_only_to_its_classifications(): void
    {
        $ana = User::factory()->create();
        $expense = $this->expenseFor($ana);
        $other = $this->expenseFor($ana);

        ExpenseClassification::create(['user_id' => $ana->id, 'expense_id' => $expense->id, 'category' => 'food']);
        ExpenseClassification::create(['user_id' => $ana->id, 'expense_id' => $other->id, 'category' => 'food']);

        $expense->delete();

        $this->assertSame(0, ExpenseClassification::where('expense_id', $expense->id)->count());
        $this->assertSame(1, ExpenseClassification::where('expense_id', $other->id)->count());
    }
}
