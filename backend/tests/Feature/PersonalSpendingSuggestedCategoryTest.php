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
 * TASK-771 (feature 20261211-categoria-sugerida-da-despesa, plan §3): a categoria de cada pessoa em "Meus
 * gastos" é a escolha dela (inclusive em branco), depois a sugerida da despesa, depois "Categoria não informada".
 * CA-03 a CA-06, CA-10 e CA-14.
 */
class PersonalSpendingSuggestedCategoryTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

    private Group $group;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-15');

        $this->ana = User::factory()->create();
        $this->bruno = User::factory()->create();
        $this->group = Group::create(['name' => 'Casa', 'created_by' => $this->ana->id]);
        $this->group->members()->attach([$this->ana->id, $this->bruno->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function expense(?string $suggested, string $date = '2026-12-10', float $total = 200, string $description = 'Despesa'): Expense
    {
        $expense = Expense::create([
            'create_date' => now(),
            'date_payment' => $date,
            'description' => $description,
            'expense_type' => 'IN_CASH',
            'installments' => 1,
            'total_value' => $total,
            'group_id' => $this->group->id,
            'user_creator_id' => $this->ana->id,
            'user_payer_id' => $this->ana->id,
            'deleted' => false,
            'suggested_category' => $suggested,
        ]);
        $expense->payers()->sync([$this->ana->id, $this->bruno->id]);

        return $expense;
    }

    private function choose(User $user, Expense $expense, ?string $category): void
    {
        ExpenseClassification::create(['user_id' => $user->id, 'expense_id' => $expense->id, 'category' => $category]);
    }

    private function categoryOf(User $user, Expense $expense, string $from = '2026-12-01', string $to = '2026-12-31'): ?string
    {
        $item = app(PersonalSpendingService::class)->items($user, Carbon::parse($from), Carbon::parse($to))
            ->firstWhere('expense_id', $expense->id);

        return $item['category'];
    }

    public function test_without_a_choice_the_suggestion_is_the_category(): void
    {
        $expense = $this->expense('food');

        $this->assertSame('food', $this->categoryOf($this->bruno, $expense));
        $this->assertSame('food', $this->categoryOf($this->ana, $expense));
    }

    public function test_no_choice_and_no_suggestion_is_not_informed(): void
    {
        $this->assertNull($this->categoryOf($this->bruno, $this->expense(null)));
    }

    public function test_a_personal_choice_wins_over_the_suggestion_and_only_for_that_person(): void
    {
        $expense = $this->expense('food');
        $this->choose($this->ana, $expense, 'transport');

        $this->assertSame('transport', $this->categoryOf($this->ana, $expense));
        $this->assertSame('food', $this->categoryOf($this->bruno, $expense), 'a escolha da Ana nunca aparece para o Bruno');
    }

    public function test_a_blank_choice_wins_over_the_suggestion_and_only_for_that_person(): void
    {
        $expense = $this->expense('food');
        $this->choose($this->ana, $expense, null);

        $this->assertNull($this->categoryOf($this->ana, $expense));
        $this->assertSame('food', $this->categoryOf($this->bruno, $expense));
    }

    public function test_changing_the_suggestion_changes_it_only_for_who_never_chose(): void
    {
        $expense = $this->expense('food');
        $this->choose($this->ana, $expense, null);
        $expense->update(['suggested_category' => 'leisure']);

        $this->assertSame('leisure', $this->categoryOf($this->bruno, $expense));
        $this->assertNull($this->categoryOf($this->ana, $expense), 'quem escolheu (inclusive em branco) não muda');
    }

    public function test_an_invalid_stored_suggestion_comes_back_as_not_informed(): void
    {
        $expense = $this->expense('categoria-removida');

        $this->assertNull($this->categoryOf($this->bruno, $expense));
    }

    public function test_the_item_carries_the_valid_suggestion_and_the_personal_item_none(): void
    {
        $expense = $this->expense('food');
        $this->choose($this->bruno, $expense, 'transport');
        PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'date' => '2026-12-12', 'category' => 'health']);

        $items = app(PersonalSpendingService::class)->items($this->bruno, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'))
            ->keyBy('kind');

        $this->assertSame('food', $items['shared']['suggested_category']);
        $this->assertSame('transport', $items['shared']['category']);
        $this->assertNull($items['personal']['suggested_category']);
    }

    public function test_the_suggestion_also_reaches_an_occurrence_that_comes_from_a_sealed_cycle(): void
    {
        $expense = $this->expense('housing', '2026-11-10');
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

        $this->assertSame('housing', $this->categoryOf($this->bruno, $expense, '2026-11-01', '2026-11-30'));
    }

    public function test_the_list_the_totals_and_the_filter_agree_on_a_month_with_suggestions_choices_and_blanks(): void
    {
        $a = $this->expense('food', '2026-12-02', 100, 'A sugerida');
        $b = $this->expense('food', '2026-12-03', 40, 'B escolhida');
        $c = $this->expense('food', '2026-12-04', 60, 'C em branco');
        $d = $this->expense(null, '2026-12-05', 20, 'D nada');
        $this->choose($this->bruno, $b, 'transport');
        $this->choose($this->bruno, $c, null);
        PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'date' => '2026-12-06', 'amount' => 10, 'category' => 'food']);

        $service = app(PersonalSpendingService::class);
        $month = [Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31')];
        $view = $service->view($this->bruno, ...$month);

        $byCategory = collect($view['by_category'])->pluck('total_cents', 'category')->all();
        // food: A (50,00) + privado (10,00); transport: B (20,00); sem categoria: C (30,00) + D (10,00).
        $this->assertSame(['food' => 6000, 'transport' => 2000, 'none' => 4000], $byCategory);
        $this->assertSame($view['total_cents'], array_sum($byCategory));

        foreach (['food', 'transport', 'none'] as $filter) {
            $filtered = $service->view($this->bruno, ...$month, ...[null, $filter]);

            $this->assertSame($byCategory[$filter], $filtered['total_cents'], "filtro {$filter}");
            $this->assertSame($byCategory[$filter], array_sum(array_column($filtered['items'], 'amount_cents')), "itens do filtro {$filter}");
            $this->assertSame([['category' => $filter, 'total_cents' => $byCategory[$filter]]], $filtered['by_category']);
        }
    }
}
