<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseClassification;
use App\Models\Group;
use App\Models\GroupCycleSnapshot;
use App\Models\PersonalExpense;
use App\Models\User;
use App\Services\CycleSummaryService;
use App\Services\PersonalSpendingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Os itens de "Meus gastos" no formato da tela: cotas dos grupos mais lançamentos privados, cada um com a
 * categoria do próprio usuário (feature 20261206-controle-de-gastos-pessoais, plan §2.1 passo 6, TASK-712).
 * Cobre CA-01 (origem em cada item), CA-07 (a classificação é por usuário) e CA-08 (isolamento).
 */
class PersonalSpendingServiceItemsTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

    private Group $group;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = User::factory()->create(['name' => 'Ana Silva']);
        $this->bruno = User::factory()->create(['name' => 'Bruno Costa']);
        $this->group = $this->groupOf('Casa', [$this->ana, $this->bruno]);
    }

    /**
     * @param  array<int, User>  $members
     */
    private function groupOf(string $name, array $members): Group
    {
        $group = Group::create(['name' => $name, 'created_by' => $members[0]->id]);
        $group->members()->attach(array_map(fn (User $user) => $user->id, $members));

        return $group;
    }

    private function expense(Group $group, float $total, string $date, string $type = 'IN_CASH', int $installments = 1): Expense
    {
        $expense = Expense::create([
            'create_date' => now(),
            'date_payment' => $date,
            'description' => 'Despesa '.$date,
            'expense_type' => $type,
            'installments' => $installments,
            'total_value' => $total,
            'group_id' => $group->id,
            'user_creator_id' => $this->ana->id,
            'user_payer_id' => $this->ana->id,
            'deleted' => false,
        ]);
        $expense->payers()->sync([$this->ana->id, $this->bruno->id]);

        return $expense;
    }

    private function classify(User $user, Expense $expense, string $category): void
    {
        ExpenseClassification::create(['user_id' => $user->id, 'expense_id' => $expense->id, 'category' => $category]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function items(User $user, string $from, string $to): array
    {
        return app(PersonalSpendingService::class)
            ->items($user, Carbon::parse($from), Carbon::parse($to))
            ->sortBy('key')
            ->values()
            ->all();
    }

    public function test_a_shared_item_and_a_personal_item_come_with_their_origin(): void
    {
        $this->expense($this->group, 200, '2026-12-10');
        PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'description' => 'Padaria', 'date' => '2026-12-12', 'amount' => 50, 'category' => 'food']);

        $items = collect($this->items($this->bruno, '2026-12-01', '2026-12-31'))->keyBy('kind');

        $this->assertCount(2, $items);
        $this->assertSame(['type' => 'group', 'group_id' => $this->group->id, 'name' => 'Casa'], $items['shared']['origin']);
        $this->assertSame(10000, $items['shared']['amount_cents']);
        $this->assertNull($items['shared']['category']);
        $this->assertSame(['type' => 'personal', 'group_id' => null, 'name' => 'Pessoal'], $items['personal']['origin']);
        $this->assertSame(5000, $items['personal']['amount_cents']);
        $this->assertSame('food', $items['personal']['category']);
        $this->assertSame('Padaria', $items['personal']['description']);
    }

    public function test_the_keys_are_stable_and_distinguish_kind_and_occurrence(): void
    {
        $expense = $this->expense($this->group, 200, '2026-12-10');
        $personal = PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'date' => '2026-12-12']);

        $keys = array_column($this->items($this->bruno, '2026-12-01', '2026-12-31'), 'key');

        $this->assertEqualsCanonicalizing(["s:{$expense->id}:2026-12-10", "p:{$personal->id}"], $keys);
        // A mesma consulta duas vezes dá as mesmas chaves.
        $this->assertSame($keys, array_column($this->items($this->bruno, '2026-12-01', '2026-12-31'), 'key'));
    }

    public function test_personal_expenses_of_another_user_deleted_or_of_another_month_do_not_come(): void
    {
        $mine = PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'date' => '2026-12-12']);
        PersonalExpense::factory()->create(['user_id' => $this->ana->id, 'date' => '2026-12-12']);
        PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'date' => '2026-12-13', 'deleted' => true]);
        PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'date' => '2026-11-30']);
        PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'date' => '2027-01-01']);

        $items = $this->items($this->bruno, '2026-12-01', '2026-12-31');

        $this->assertCount(1, $items);
        $this->assertSame("p:{$mine->id}", $items[0]['key']);
    }

    public function test_the_edges_of_the_month_are_included_for_personal_expenses(): void
    {
        PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'date' => '2026-12-01']);
        PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'date' => '2026-12-31']);

        $this->assertCount(2, $this->items($this->bruno, '2026-12-01', '2026-12-31'));
    }

    public function test_a_user_without_groups_still_gets_his_personal_expenses(): void
    {
        $alone = User::factory()->create();
        PersonalExpense::factory()->create(['user_id' => $alone->id, 'date' => '2026-12-12', 'amount' => 33.33]);

        $items = $this->items($alone, '2026-12-01', '2026-12-31');

        $this->assertCount(1, $items);
        $this->assertSame(3333, $items[0]['amount_cents']);
    }

    public function test_the_classification_applies_to_every_installment_of_the_same_expense(): void
    {
        $expense = $this->expense($this->group, 360, '2026-10-05', 'IN_INSTALLMENTS', 3);
        foreach ([[1, '2026-10-05'], [2, '2026-11-05'], [3, '2026-12-05']] as [$number, $date]) {
            $expense->quotas()->create(['date_expected' => $date, 'number' => $number, 'paid' => false, 'value_quota' => 120]);
        }
        $this->classify($this->bruno, $expense, 'housing');

        $items = $this->items($this->bruno, '2026-10-01', '2026-12-31');

        $this->assertCount(3, $items);
        $this->assertSame(['housing', 'housing', 'housing'], array_column($items, 'category'));
    }

    public function test_the_classification_of_another_user_never_shows_and_each_user_sees_his_own(): void
    {
        $expense = $this->expense($this->group, 200, '2026-12-10');
        $this->classify($this->ana, $expense, 'leisure');
        $this->classify($this->bruno, $expense, 'housing');

        $this->assertSame('leisure', $this->items($this->ana, '2026-12-01', '2026-12-31')[0]['category']);
        $this->assertSame('housing', $this->items($this->bruno, '2026-12-01', '2026-12-31')[0]['category']);

        // Só a Ana classificou: o Bruno não herda a dela, fica sem categoria.
        ExpenseClassification::where('user_id', $this->bruno->id)->delete();

        $this->assertNull($this->items($this->bruno, '2026-12-01', '2026-12-31')[0]['category']);
    }

    public function test_the_classification_does_not_change_the_amount(): void
    {
        $expense = $this->expense($this->group, 200, '2026-12-10');
        $before = $this->items($this->bruno, '2026-12-01', '2026-12-31')[0]['amount_cents'];

        $this->classify($this->bruno, $expense, 'food');

        $this->assertSame($before, $this->items($this->bruno, '2026-12-01', '2026-12-31')[0]['amount_cents']);
        $this->assertSame('200.00', Expense::find($expense->id)->total_value);
    }

    public function test_an_item_without_classification_is_sem_categoria(): void
    {
        $this->expense($this->group, 200, '2026-12-10');

        $this->assertNull($this->items($this->bruno, '2026-12-01', '2026-12-31')[0]['category']);
    }

    public function test_the_classification_also_reaches_an_occurrence_that_comes_from_a_sealed_cycle(): void
    {
        $expense = $this->expense($this->group, 200, '2026-11-10');
        $summary = app(CycleSummaryService::class)->compute($this->group, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'));
        GroupCycleSnapshot::create([
            'group_id' => $this->group->id,
            'cycle_start' => '2026-11-01',
            'cycle_end' => '2026-11-30',
            'totals' => $summary['totals'],
            'expenses' => $summary['expenses'],
            'balances' => $summary['balances'],
            'settlements' => $summary['settlements'],
            'settled_at' => now(),
        ]);
        $this->classify($this->bruno, $expense, 'transport');

        $items = $this->items($this->bruno, '2026-11-01', '2026-11-30');

        $this->assertCount(1, $items);
        $this->assertSame('transport', $items[0]['category']);
    }

    public function test_a_stored_category_that_is_no_longer_valid_comes_back_as_sem_categoria(): void
    {
        $expense = $this->expense($this->group, 200, '2026-12-10');
        $this->classify($this->bruno, $expense, 'categoria-removida');
        PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'date' => '2026-12-12', 'category' => 'categoria-removida']);

        foreach ($this->items($this->bruno, '2026-12-01', '2026-12-31') as $item) {
            $this->assertNull($item['category']);
        }
    }

    public function test_a_classification_for_an_expense_the_user_lost_access_to_does_not_bring_it_back(): void
    {
        $expense = $this->expense($this->group, 200, '2026-12-10');
        $this->classify($this->bruno, $expense, 'food');

        $this->group->members()->detach($this->bruno->id);

        $this->assertSame([], $this->items($this->bruno, '2026-12-01', '2026-12-31'));
    }

    public function test_the_private_expenses_survive_when_the_user_loses_access_to_every_group(): void
    {
        $this->expense($this->group, 200, '2026-12-10');
        PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'date' => '2026-12-12']);

        $this->group->members()->detach($this->bruno->id);

        $items = $this->items($this->bruno, '2026-12-01', '2026-12-31');

        $this->assertCount(1, $items);
        $this->assertSame('personal', $items[0]['kind']);
    }
}
