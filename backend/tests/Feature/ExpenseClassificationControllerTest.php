<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseClassification;
use App\Models\Group;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * `PUT /api/me/spending/classifications/{expenseId}`: a categoria privada que cada usuário dá a uma despesa
 * de grupo (feature 20261206-controle-de-gastos-pessoais, plan §3.2 e D5, TASK-716). Cobre CA-07 (duas contas,
 * categorias diferentes, despesa intacta) e CA-08 (404 uniforme). "Agora" é 15/12/2026, congelado.
 */
class ExpenseClassificationControllerTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

    private User $carla;

    private Group $casa;

    private Expense $expense;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-15');

        $this->ana = User::factory()->create();
        $this->bruno = User::factory()->create();
        $this->carla = User::factory()->create();
        $this->casa = Group::create(['name' => 'Casa', 'created_by' => $this->ana->id]);
        $this->casa->members()->attach([$this->ana->id, $this->bruno->id, $this->carla->id]);
        $this->expense = $this->expenseIn($this->casa, [$this->ana, $this->bruno]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  array<int, User>  $participants
     */
    private function expenseIn(Group $group, array $participants): Expense
    {
        $expense = Expense::create([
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
        $expense->payers()->sync(array_map(fn (User $user) => $user->id, $participants));

        return $expense;
    }

    private function classify(User $user, int|string $expenseId, mixed $category)
    {
        return $this->withToken(auth('api')->login($user))
            ->putJson('/api/me/spending/classifications/'.$expenseId, ['category' => $category]);
    }

    private function itemCategory(User $user): ?string
    {
        $items = $this->withToken(auth('api')->login($user))->getJson('/api/me/spending?month=2026-12')->json('items');

        return collect($items)->firstWhere('expense_id', $this->expense->id)['category'];
    }

    public function test_it_requires_authentication(): void
    {
        $this->putJson('/api/me/spending/classifications/'.$this->expense->id, ['category' => 'food'])->assertStatus(401);
        $this->assertSame(0, ExpenseClassification::count());
    }

    public function test_a_valid_category_is_saved_and_shows_in_the_month(): void
    {
        $this->classify($this->bruno, $this->expense->id, 'housing')
            ->assertOk()
            ->assertJsonPath('expense_id', $this->expense->id)
            ->assertJsonPath('category', 'housing')
            ->assertJsonPath('category_label', 'Moradia');

        $this->assertSame('housing', $this->itemCategory($this->bruno));
    }

    public function test_classifying_again_replaces_the_category_without_duplicating_the_row(): void
    {
        $this->classify($this->bruno, $this->expense->id, 'food')->assertOk();
        $this->classify($this->bruno, $this->expense->id, 'leisure')->assertOk();

        $this->assertSame(1, ExpenseClassification::where('user_id', $this->bruno->id)->count());
        $this->assertSame('leisure', $this->itemCategory($this->bruno));
    }

    public function test_null_removes_the_classification(): void
    {
        $this->classify($this->bruno, $this->expense->id, 'food')->assertOk();

        $this->classify($this->bruno, $this->expense->id, null)
            ->assertOk()
            ->assertJsonPath('category', null)
            ->assertJsonPath('category_label', 'Categoria não informada');

        $this->assertSame(0, ExpenseClassification::count());
        $this->assertNull($this->itemCategory($this->bruno));

        // Remover o que não existe também é ok.
        $this->classify($this->bruno, $this->expense->id, null)->assertOk();
    }

    // --- TASK-773 (feature 20261211-categoria-sugerida-da-despesa, plan §4): "none" e a categoria efetiva ------

    public function test_none_saves_a_blank_row_that_wins_over_the_suggestion_and_only_for_that_user(): void
    {
        $this->expense->update(['suggested_category' => 'food']);

        $this->classify($this->bruno, $this->expense->id, 'none')
            ->assertOk()
            ->assertJsonPath('expense_id', $this->expense->id)
            ->assertJsonPath('category', null)
            ->assertJsonPath('category_label', 'Categoria não informada');

        $this->assertDatabaseHas('ex_expense_classifications', ['user_id' => $this->bruno->id, 'expense_id' => $this->expense->id, 'category' => null]);
        $this->assertSame(1, ExpenseClassification::count());
        $this->assertNull($this->itemCategory($this->bruno));
        $this->assertSame('food', $this->itemCategory($this->ana), 'a escolha do Bruno não aparece para a Ana');
    }

    public function test_none_replaces_a_previous_choice_without_duplicating_the_row(): void
    {
        $this->classify($this->bruno, $this->expense->id, 'leisure')->assertOk();
        $this->classify($this->bruno, $this->expense->id, 'none')->assertOk();

        $this->assertSame(1, ExpenseClassification::where('user_id', $this->bruno->id)->count());
        $this->assertNull(ExpenseClassification::where('user_id', $this->bruno->id)->firstOrFail()->category);
    }

    public function test_none_without_a_suggestion_also_saves_the_blank_row(): void
    {
        $this->classify($this->bruno, $this->expense->id, 'none')->assertOk();

        $this->assertSame(1, ExpenseClassification::count());
        $this->assertNull($this->itemCategory($this->bruno));
    }

    public function test_null_returns_to_the_suggestion_and_the_response_carries_the_effective_category(): void
    {
        $this->expense->update(['suggested_category' => 'food']);
        $this->classify($this->bruno, $this->expense->id, 'transport')->assertOk();

        $this->classify($this->bruno, $this->expense->id, null)
            ->assertOk()
            ->assertJsonPath('category', 'food')
            ->assertJsonPath('category_label', 'Alimentação');

        $this->assertSame(0, ExpenseClassification::count());
        $this->assertSame('food', $this->itemCategory($this->bruno));
    }

    public function test_null_after_a_blank_row_also_returns_to_the_suggestion(): void
    {
        $this->expense->update(['suggested_category' => 'food']);
        $this->classify($this->bruno, $this->expense->id, 'none')->assertOk();

        $this->classify($this->bruno, $this->expense->id, null)->assertOk()->assertJsonPath('category', 'food');

        $this->assertSame(0, ExpenseClassification::count());
    }

    public function test_none_follows_the_same_access_rules_as_any_other_value(): void
    {
        $stranger = User::factory()->create();

        $this->classify($stranger, $this->expense->id, 'none')->assertStatus(404);
        $this->classify($this->carla, $this->expense->id, 'none')->assertStatus(404);

        $this->assertSame(0, ExpenseClassification::count());
    }

    public function test_ca07_two_accounts_classify_the_same_expense_differently_without_touching_it(): void
    {
        $before = DB::table('ex_expenses')->where('id', $this->expense->id)->first();
        $payersBefore = DB::table('ex_expenses_payers')->where('expense_id', $this->expense->id)->orderBy('user_id')->pluck('user_id')->all();

        $this->classify($this->ana, $this->expense->id, 'food')->assertOk();
        $this->classify($this->bruno, $this->expense->id, 'leisure')->assertOk();

        $this->assertSame('food', $this->itemCategory($this->ana));
        $this->assertSame('leisure', $this->itemCategory($this->bruno));
        $this->assertEquals($before, DB::table('ex_expenses')->where('id', $this->expense->id)->first());
        $this->assertSame($payersBefore, DB::table('ex_expenses_payers')->where('expense_id', $this->expense->id)->orderBy('user_id')->pluck('user_id')->all());

        // Tirar a categoria de um não mexe na do outro.
        $this->classify($this->ana, $this->expense->id, null)->assertOk();
        $this->assertSame('leisure', $this->itemCategory($this->bruno));
    }

    public function test_the_classification_covers_every_installment_of_the_expense(): void
    {
        $installments = Expense::create([
            'create_date' => now(),
            'date_payment' => '2026-11-10',
            'description' => 'Sofa',
            'expense_type' => 'IN_INSTALLMENTS',
            'installments' => 3,
            'total_value' => 300,
            'group_id' => $this->casa->id,
            'user_creator_id' => $this->ana->id,
            'user_payer_id' => $this->ana->id,
            'deleted' => false,
        ]);
        $installments->payers()->sync([$this->ana->id, $this->bruno->id]);
        $installments->quotas()->create(['date_expected' => '2026-11-10', 'number' => 1, 'paid' => false, 'value_quota' => 100]);
        $installments->quotas()->create(['date_expected' => '2026-12-10', 'number' => 2, 'paid' => false, 'value_quota' => 100]);
        $this->classify($this->bruno, $installments->id, 'housing')->assertOk();

        foreach (['2026-11', '2026-12'] as $month) {
            $items = $this->withToken(auth('api')->login($this->bruno))->getJson('/api/me/spending?month='.$month)->json('items');
            $row = collect($items)->firstWhere('expense_id', $installments->id);
            $this->assertNotNull($row, $month);
            $this->assertSame('housing', $row['category'], $month);
        }
    }

    public function test_ca08_every_case_without_access_answers_the_same_404_and_saves_nothing(): void
    {
        // Membro vivo do grupo, mas fora do rateio.
        $notParticipant = $this->classify($this->carla, $this->expense->id, 'food')->assertStatus(404);

        // Despesa de um grupo em que o usuário não é membro.
        $stranger = User::factory()->create();
        $other = Group::create(['name' => 'Outro', 'created_by' => $stranger->id]);
        $other->members()->attach($stranger->id);
        $foreign = $this->expenseIn($other, [$stranger]);
        $notMember = $this->classify($this->bruno, $foreign->id, 'food')->assertStatus(404);

        // Despesa inexistente.
        $missing = $this->classify($this->bruno, 999999, 'food')->assertStatus(404);

        // Despesa excluída.
        $gone = $this->expenseIn($this->casa, [$this->ana, $this->bruno]);
        $gone->update(['deleted' => true]);
        $deleted = $this->classify($this->bruno, $gone->id, 'food')->assertStatus(404);

        foreach ([$notParticipant, $notMember, $deleted] as $response) {
            $this->assertSame($missing->json('message'), $response->json('message'));
        }
        $this->assertSame(0, ExpenseClassification::count());
    }

    public function test_a_user_who_left_the_group_or_whose_group_was_deleted_cannot_classify(): void
    {
        $this->casa->members()->detach($this->bruno->id);
        $this->classify($this->bruno, $this->expense->id, 'food')->assertStatus(404);

        $this->casa->members()->attach($this->bruno->id);
        $this->casa->update(['deleted' => 1]);
        $this->classify($this->bruno, $this->expense->id, 'food')->assertStatus(404);

        $this->assertSame(0, ExpenseClassification::count());
    }

    public function test_invalid_categories_are_rejected_with_422_and_the_field_is_required(): void
    {
        foreach (['unknown', 'NONE', 'FOOD', 123, ['food']] as $value) {
            $this->classify($this->bruno, $this->expense->id, $value)->assertStatus(422)->assertJsonValidationErrors('category');
        }

        $this->withToken(auth('api')->login($this->bruno))
            ->putJson('/api/me/spending/classifications/'.$this->expense->id, [])
            ->assertStatus(422)->assertJsonValidationErrors('category');

        $this->assertSame(0, ExpenseClassification::count());
    }

    public function test_a_non_numeric_id_does_not_reach_the_controller(): void
    {
        $this->classify($this->bruno, 'abc', 'food')->assertStatus(404);
    }

    public function test_an_id_beyond_the_integer_range_is_a_404_not_a_server_error(): void
    {
        $this->classify($this->bruno, '99999999999999999999', 'food')->assertStatus(404);
    }

    public function test_the_route_shares_the_per_user_spending_limit(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())
            ->first(fn ($route) => str_starts_with($route->uri(), 'api/me/spending/classifications'));

        $this->assertContains('throttle:spending', $route->gatherMiddleware());
        $this->assertContains('jwt.auth', $route->gatherMiddleware());

        foreach (range(1, 30) as $call) {
            $this->classify($this->bruno, $this->expense->id, 'food')->assertOk();
        }

        $this->classify($this->bruno, $this->expense->id, 'food')->assertStatus(429);
        $this->classify($this->ana, $this->expense->id, 'food')->assertOk();
    }
}
