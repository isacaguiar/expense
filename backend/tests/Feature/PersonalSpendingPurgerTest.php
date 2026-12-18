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
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * `PersonalSpendingPurger::forUser`: apaga só os dados de "Meus gastos" do titular (feature
 * 20261206-controle-de-gastos-pessoais, plan §3.4 e D7, TASK-717).
 */
class PersonalSpendingPurgerTest extends TestCase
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

        $group = Group::create(['name' => 'Casa', 'created_by' => $this->ana->id]);
        $group->members()->attach([$this->ana->id, $this->bruno->id]);
        $this->expense = Expense::create([
            'create_date' => now(),
            'date_payment' => '2026-12-03',
            'description' => 'Mercado',
            'expense_type' => 'IN_CASH',
            'installments' => 1,
            'total_value' => 200,
            'group_id' => $group->id,
            'user_creator_id' => $this->ana->id,
            'user_payer_id' => $this->ana->id,
            'deleted' => false,
        ]);
        $this->expense->payers()->sync([$this->ana->id, $this->bruno->id]);
    }

    private function seedData(): void
    {
        foreach ([$this->ana, $this->bruno] as $user) {
            PersonalExpense::factory()->count(2)->create(['user_id' => $user->id]);
            PersonalExpense::factory()->create(['user_id' => $user->id, 'deleted' => true]);
            ExpenseClassification::create(['user_id' => $user->id, 'expense_id' => $this->expense->id, 'category' => 'food']);
        }
    }

    /**
     * @return array<string, int>
     */
    private function snapshotOfEverythingElse(): array
    {
        return [
            'expenses' => DB::table('ex_expenses')->count(),
            'payers' => DB::table('ex_expenses_payers')->count(),
            'groups' => DB::table('ex_groups')->count(),
            'members' => DB::table('ex_groups_members')->count(),
            'users' => DB::table('ex_users')->count(),
        ];
    }

    public function test_it_deletes_only_the_holders_expenses_including_logically_deleted_ones_and_classifications(): void
    {
        $this->seedData();
        $others = $this->snapshotOfEverythingElse();

        $counts = app(PersonalSpendingPurger::class)->forUser($this->ana->id);

        $this->assertSame(['personal_expenses' => 3, 'classifications' => 1], $counts);
        $this->assertSame(0, PersonalExpense::where('user_id', $this->ana->id)->count());
        $this->assertSame(0, ExpenseClassification::where('user_id', $this->ana->id)->count());

        // O Bruno segue com tudo, inclusive o lançamento já excluído logicamente.
        $this->assertSame(3, PersonalExpense::where('user_id', $this->bruno->id)->count());
        $this->assertSame(1, ExpenseClassification::where('user_id', $this->bruno->id)->count());

        // Despesas, participantes, grupos, membros e usuários não mudam.
        $this->assertSame($others, $this->snapshotOfEverythingElse());
        $this->assertTrue(User::whereKey($this->ana->id)->exists());
    }

    public function test_a_second_call_returns_zeros_and_does_not_fail(): void
    {
        $this->seedData();
        $purger = app(PersonalSpendingPurger::class);

        $purger->forUser($this->ana->id);

        $this->assertSame(['personal_expenses' => 0, 'classifications' => 0], $purger->forUser($this->ana->id));
        $this->assertSame(3, PersonalExpense::where('user_id', $this->bruno->id)->count());
    }

    public function test_a_user_without_data_gets_zeros_and_nothing_else_changes(): void
    {
        $this->seedData();
        $stranger = User::factory()->create();

        $this->assertSame(['personal_expenses' => 0, 'classifications' => 0], app(PersonalSpendingPurger::class)->forUser($stranger->id));
        $this->assertSame(6, PersonalExpense::count());
        $this->assertSame(2, ExpenseClassification::count());
    }

    public function test_only_the_account_lifecycle_service_calls_the_purger(): void
    {
        // Feature 20261116-exclusao-de-conta (plan C8): a exclusão de conta é o único chamador. Qualquer outro
        // arquivo que passe a usar o serviço é um hard delete novo e precisa de aval (Constitution §5.2).
        $files = Finder::create()->files()->name('*.php')->in([base_path('app'), base_path('routes'), base_path('database'), base_path('config'), base_path('bootstrap')]);

        $callers = [];
        foreach ($files as $file) {
            // Uso real: importar, instanciar ou referenciar a classe. Menção em comentário não conta.
            if (preg_match('/(use\s+[\w\\\\]*PersonalSpendingPurger\b|new\s+PersonalSpendingPurger|PersonalSpendingPurger::)/', $file->getContents()) && $file->getFilename() !== 'PersonalSpendingPurger.php') {
                $callers[] = str_replace('\\', '/', $file->getRelativePathname());
            }
        }

        $this->assertSame(['Services/AccountLifecycleService.php'], $callers);
    }
}
