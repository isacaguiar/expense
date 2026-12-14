<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseClassification;
use App\Models\Group;
use App\Models\PersonalExpense;
use App\Models\User;
use App\Services\PersonalSpendingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * A visão mensal que a API entrega: filtros, total e subtotais por categoria em centavos, ordem e paginação
 * (feature 20261206-controle-de-gastos-pessoais, plan §1.1 e §2.1 passo 7, TASK-713). Cobre CA-01: dois
 * grupos e um lançamento pessoal somam R$ 230, filtrar pela origem pessoal dá R$ 50, e em cada seleção a soma
 * dos subtotais é o total.
 */
class PersonalSpendingServiceViewTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

    private Group $casa;

    private Group $viagem;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = User::factory()->create();
        $this->bruno = User::factory()->create();
        $this->casa = $this->groupOf('Casa', [$this->ana, $this->bruno]);
        $this->viagem = $this->groupOf('Viagem', [$this->ana, $this->bruno]);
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

    private function expense(Group $group, float $total, string $date): Expense
    {
        $expense = Expense::create([
            'create_date' => now(),
            'date_payment' => $date,
            'description' => 'Despesa '.$date,
            'expense_type' => 'IN_CASH',
            'installments' => 1,
            'total_value' => $total,
            'group_id' => $group->id,
            'user_creator_id' => $this->ana->id,
            'user_payer_id' => $this->ana->id,
            'deleted' => false,
        ]);
        $expense->payers()->sync([$this->ana->id, $this->bruno->id]);

        return $expense;
    }

    private function personal(float $amount, string $date, ?string $category = null, ?User $user = null): PersonalExpense
    {
        return PersonalExpense::factory()->create([
            'user_id' => ($user ?? $this->bruno)->id,
            'date' => $date,
            'amount' => $amount,
            'category' => $category,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function monthView(?string $origin = null, ?string $category = null, int $page = 1, int $perPage = 50, ?User $user = null): array
    {
        return app(PersonalSpendingService::class)->view(
            $user ?? $this->bruno,
            Carbon::parse('2026-12-01'),
            Carbon::parse('2026-12-31'),
            $origin,
            $category,
            $page,
            $perPage,
        );
    }

    /**
     * Cenário do CA-01: cotas de R$ 100 (Casa) e R$ 80 (Viagem) e um lançamento pessoal de R$ 50.
     */
    private function ca01(): void
    {
        $this->expense($this->casa, 200, '2026-12-03');
        $this->expense($this->viagem, 160, '2026-12-04');
        $this->personal(50, '2026-12-05', 'food');
    }

    /**
     * @param  array<string, mixed>  $view
     */
    private function assertSubtotalsReconcile(array $view): void
    {
        $this->assertSame($view['total_cents'], array_sum(array_column($view['by_category'], 'total_cents')));
    }

    public function test_ca01_two_groups_and_a_personal_expense_add_up_and_each_origin_filter_reconciles(): void
    {
        $this->ca01();

        $all = $this->monthView();
        $this->assertSame(23000, $all['total_cents']);
        $this->assertSame(3, $all['total_items']);
        $this->assertSubtotalsReconcile($all);

        $personal = $this->monthView('personal');
        $this->assertSame(5000, $personal['total_cents']);
        $this->assertSame(1, $personal['total_items']);
        $this->assertSubtotalsReconcile($personal);

        $casa = $this->monthView('group:'.$this->casa->id);
        $this->assertSame(10000, $casa['total_cents']);
        $this->assertSubtotalsReconcile($casa);

        $viagem = $this->monthView('group:'.$this->viagem->id);
        $this->assertSame(8000, $viagem['total_cents']);
        $this->assertSubtotalsReconcile($viagem);
    }

    public function test_the_subtotals_follow_the_fixed_category_order_with_sem_categoria_last_and_skip_empty_ones(): void
    {
        $this->personal(10, '2026-12-01', 'other');
        $this->personal(20, '2026-12-02', 'food');
        $this->personal(30, '2026-12-03', 'food');
        $this->personal(40, '2026-12-04');
        $this->personal(5, '2026-12-05', 'housing');

        $view = $this->monthView();

        $this->assertSame([
            ['category' => 'food', 'total_cents' => 5000],
            ['category' => 'housing', 'total_cents' => 500],
            ['category' => 'other', 'total_cents' => 1000],
            ['category' => 'none', 'total_cents' => 4000],
        ], $view['by_category']);
        $this->assertSubtotalsReconcile($view);
    }

    public function test_the_category_filter_narrows_the_total_and_the_subtotals(): void
    {
        $classified = $this->expense($this->casa, 200, '2026-12-03');
        ExpenseClassification::create(['user_id' => $this->bruno->id, 'expense_id' => $classified->id, 'category' => 'housing']);
        $this->expense($this->viagem, 160, '2026-12-04');
        $this->personal(50, '2026-12-05', 'food');
        $this->personal(7, '2026-12-06');

        $housing = $this->monthView(null, 'housing');
        $this->assertSame(10000, $housing['total_cents']);
        $this->assertSame([['category' => 'housing', 'total_cents' => 10000]], $housing['by_category']);

        // "Categoria não informada": a cota não classificada da Viagem e o lançamento pessoal sem categoria.
        $none = $this->monthView(null, 'none');
        $this->assertSame(8700, $none['total_cents']);
        $this->assertSame(2, $none['total_items']);
        $this->assertSubtotalsReconcile($none);
    }

    public function test_the_origin_and_category_filters_combine(): void
    {
        $this->expense($this->casa, 200, '2026-12-03');
        $this->personal(50, '2026-12-05', 'food');
        $this->personal(30, '2026-12-06', 'leisure');

        $view = $this->monthView('personal', 'food');

        $this->assertSame(5000, $view['total_cents']);
        $this->assertSame(1, $view['total_items']);
    }

    public function test_a_filter_that_matches_nothing_returns_an_empty_view_without_an_error(): void
    {
        $this->ca01();
        $stranger = Group::create(['name' => 'Alheio', 'created_by' => $this->ana->id]);

        foreach (['group:'.$stranger->id, 'group:999999', 'group:abc', 'group:0', 'group:1;DROP', 'outra', ''] as $origin) {
            $view = $this->monthView($origin);

            $this->assertSame(0, $view['total_cents'], "origem {$origin}");
            $this->assertSame([], $view['items'], "origem {$origin}");
            $this->assertSame([], $view['by_category'], "origem {$origin}");
        }

        $this->assertSame(0, $this->monthView(null, 'unknown')['total_cents']);
        $this->assertSame(0, $this->monthView(null, '')['total_cents']);
    }

    public function test_the_totals_are_in_cents_so_ten_and_twenty_cents_make_thirty(): void
    {
        $this->personal(0.10, '2026-12-01');
        $this->personal(0.20, '2026-12-02');

        $view = $this->monthView();

        $this->assertSame(30, $view['total_cents']);
        $this->assertSame([['category' => 'none', 'total_cents' => 30]], $view['by_category']);
    }

    public function test_the_items_come_in_descending_date_order_with_ties_broken_by_key(): void
    {
        $a = $this->personal(1, '2026-12-10');
        $b = $this->personal(2, '2026-12-10');
        $old = $this->personal(3, '2026-12-02');
        $new = $this->personal(4, '2026-12-20');

        $keys = array_column($this->monthView()['items'], 'key');

        $this->assertSame(["p:{$new->id}", "p:{$a->id}", "p:{$b->id}", "p:{$old->id}"], $keys);
    }

    public function test_pagination_slices_the_list_but_the_totals_cover_every_page(): void
    {
        foreach (range(1, 5) as $day) {
            $this->personal(10, sprintf('2026-12-%02d', $day));
        }

        $first = $this->monthView(null, null, 1, 2);
        $second = $this->monthView(null, null, 2, 2);
        $third = $this->monthView(null, null, 3, 2);
        $beyond = $this->monthView(null, null, 4, 2);

        $this->assertSame([2, 2, 1, 0], [count($first['items']), count($second['items']), count($third['items']), count($beyond['items'])]);
        $this->assertSame(5, $first['total_items']);

        foreach ([$first, $second, $third, $beyond] as $page) {
            $this->assertSame(5000, $page['total_cents']);
            $this->assertSubtotalsReconcile($page);
        }

        // Sem repetir nem pular item entre as páginas.
        $keys = array_merge(array_column($first['items'], 'key'), array_column($second['items'], 'key'), array_column($third['items'], 'key'));
        $this->assertCount(5, array_unique($keys));
    }

    public function test_the_page_size_is_clamped(): void
    {
        $this->personal(10, '2026-12-01');

        $this->assertSame(1, $this->monthView(null, null, 1, 0)['per_page']);
        $this->assertSame(100, $this->monthView(null, null, 1, 1000)['per_page']);
        $this->assertSame(50, $this->monthView()['per_page']);
        $this->assertSame(1, $this->monthView(null, null, -3)['page']);
    }

    public function test_the_origins_list_is_not_narrowed_by_the_filters(): void
    {
        $this->ca01();

        $origins = $this->monthView('personal', 'food')['origins'];

        $this->assertSame([
            ['type' => 'personal', 'group_id' => null, 'name' => 'Pessoal'],
            ['type' => 'group', 'group_id' => $this->casa->id, 'name' => 'Casa'],
            ['type' => 'group', 'group_id' => $this->viagem->id, 'name' => 'Viagem'],
        ], $origins);
    }

    public function test_the_origins_list_leaves_out_pessoal_when_there_is_no_personal_expense_in_the_month(): void
    {
        $this->expense($this->casa, 200, '2026-12-03');

        $origins = $this->monthView()['origins'];

        $this->assertSame([['type' => 'group', 'group_id' => $this->casa->id, 'name' => 'Casa']], $origins);
    }

    public function test_an_empty_month_gives_a_zeroed_view(): void
    {
        $view = $this->monthView();

        $this->assertSame(0, $view['total_cents']);
        $this->assertSame([], $view['items']);
        $this->assertSame([], $view['by_category']);
        $this->assertSame([], $view['origins']);
        $this->assertSame(0, $view['total_items']);
    }

    public function test_another_users_data_never_enters_the_totals(): void
    {
        $this->ca01();
        $this->personal(999, '2026-12-07', 'food', $this->ana);

        $this->assertSame(23000, $this->monthView()['total_cents']);
    }
}
