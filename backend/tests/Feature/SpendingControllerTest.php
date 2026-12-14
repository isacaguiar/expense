<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseClassification;
use App\Models\Group;
use App\Models\PersonalExpense;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * `GET /api/me/spending`: o contrato HTTP de "Meus gastos" (feature 20261206-controle-de-gastos-pessoais,
 * plan §1.1, TASK-714). A consolidação em si é coberta pelos testes do `PersonalSpendingService`; aqui ficam
 * a autenticação, a validação, o formato em reais, o escopo e o limitador por usuário.
 *
 * "Agora" é 15/12/2026, congelado: a janela de 1 minuto do limitador não vira durante o teste.
 */
class SpendingControllerTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

    private Group $casa;

    private Group $viagem;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-15');

        $this->ana = User::factory()->create(['name' => 'Ana Silva']);
        $this->bruno = User::factory()->create(['name' => 'Bruno Costa']);
        $this->casa = $this->groupOf('Casa');
        $this->viagem = $this->groupOf('Viagem');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function groupOf(string $name): Group
    {
        $group = Group::create(['name' => $name, 'created_by' => $this->ana->id]);
        $group->members()->attach([$this->ana->id, $this->bruno->id]);

        return $group;
    }

    private function expense(Group $group, float $total, string $date): Expense
    {
        $expense = Expense::create([
            'create_date' => now(),
            'date_payment' => $date,
            'description' => 'Despesa '.$group->name,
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

    /**
     * Cenário do CA-01: cotas de R$ 100 (Casa) e R$ 80 (Viagem) e um lançamento pessoal de R$ 50.
     */
    private function ca01(): void
    {
        $this->expense($this->casa, 200, '2026-12-03');
        $this->expense($this->viagem, 160, '2026-12-04');
        PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'description' => 'Padaria', 'date' => '2026-12-05', 'amount' => 50, 'category' => 'food']);
    }

    private function spendingAs(User $user, string $query = 'month=2026-12')
    {
        return $this->withToken(auth('api')->login($user))->getJson('/api/me/spending?'.$query);
    }

    public function test_it_requires_authentication(): void
    {
        $this->getJson('/api/me/spending?month=2026-12')->assertStatus(401);
        $this->withToken('token-invalido')->getJson('/api/me/spending?month=2026-12')->assertStatus(401);
    }

    public function test_it_returns_the_contract_with_values_in_reais(): void
    {
        $this->ca01();

        $response = $this->spendingAs($this->bruno)->assertOk();

        $response->assertJsonStructure([
            'month', 'categories', 'total', 'by_category', 'items', 'page', 'per_page', 'total_items', 'origins',
        ]);
        $response->assertJsonPath('month', '2026-12');
        $response->assertJsonPath('total', 230);
        $response->assertJsonPath('total_items', 3);
        $response->assertJsonPath('page', 1);
        $response->assertJsonPath('per_page', 50);
        $this->assertSame(['food', 'housing', 'transport', 'health', 'leisure', 'other'], array_column($response->json('categories'), 'key'));

        $byCategory = collect($response->json('by_category'))->keyBy('category');
        $this->assertEquals(50, $byCategory['food']['total']);
        $this->assertSame('Alimentação', $byCategory['food']['label']);
        $this->assertEquals(180, $byCategory['none']['total']);
        $this->assertSame('Categoria não informada', $byCategory['none']['label']);

        $items = collect($response->json('items'))->keyBy('kind');
        $shared = collect($response->json('items'))->firstWhere('origin.name', 'Casa');
        $this->assertEquals(100, $shared['amount']);
        $this->assertSame('shared', $shared['kind']);
        $this->assertNull($shared['category']);
        $this->assertSame('Categoria não informada', $shared['category_label']);
        $this->assertEquals(50, $items['personal']['amount']);
        $this->assertSame('Padaria', $items['personal']['description']);
        $this->assertSame('Alimentação', $items['personal']['category_label']);
        $this->assertSame(['type' => 'personal', 'group_id' => null, 'name' => 'Pessoal'], $items['personal']['origin']);
    }

    public function test_the_items_carry_the_expense_type_label_and_the_personal_block(): void
    {
        $this->expense($this->casa, 100, '2026-12-03');
        PersonalExpense::factory()->fixed()->create(['user_id' => $this->bruno->id, 'date' => '2026-10-05', 'amount' => 30]);

        $items = collect($this->spendingAs($this->bruno)->json('items'));

        $shared = $items->firstWhere('kind', 'shared');
        $this->assertSame('IN_CASH', $shared['expense_type']);
        $this->assertSame('À Vista', $shared['expense_type_label']);
        $this->assertNull($shared['personal']);

        $fixed = $items->firstWhere('kind', 'personal');
        $this->assertSame('FIXED', $fixed['expense_type']);
        $this->assertSame('Fixa', $fixed['expense_type_label']);
        $this->assertSame('2026-10-05', $fixed['personal']['start_date']);
        $this->assertEquals(30, $fixed['personal']['total_amount']);
        $this->assertTrue($fixed['personal']['can_delete']);
        $this->assertFalse($fixed['personal']['edit_locked']);
    }

    public function test_the_response_carries_the_users_own_classification(): void
    {
        $expense = $this->expense($this->casa, 200, '2026-12-03');
        ExpenseClassification::create(['user_id' => $this->bruno->id, 'expense_id' => $expense->id, 'category' => 'housing']);
        ExpenseClassification::create(['user_id' => $this->ana->id, 'expense_id' => $expense->id, 'category' => 'leisure']);

        $this->assertSame('housing', $this->spendingAs($this->bruno)->json('items.0.category'));
        $this->assertSame('leisure', $this->spendingAs($this->ana)->json('items.0.category'));
    }

    public function test_the_item_carries_the_suggested_category_and_its_label_and_the_effective_category_follows_it(): void
    {
        $expense = $this->expense($this->casa, 200, '2026-12-03');
        $expense->update(['suggested_category' => 'food']);

        $item = $this->spendingAs($this->bruno)->json('items.0');
        $this->assertSame('food', $item['category'], 'sem escolha, a sugerida vale');
        $this->assertSame('food', $item['suggested_category']);
        $this->assertSame('Alimentação', $item['suggested_category_label']);

        ExpenseClassification::create(['user_id' => $this->bruno->id, 'expense_id' => $expense->id, 'category' => null]);
        $item = $this->spendingAs($this->bruno)->json('items.0');
        $this->assertNull($item['category'], 'em branco de propósito vence a sugerida');
        $this->assertSame('Categoria não informada', $item['category_label']);
        $this->assertSame('food', $item['suggested_category'], 'a sugerida continua visível para "Voltar à sugerida"');
        $this->assertSame('food', $this->spendingAs($this->ana)->json('items.0.category'), 'a escolha do Bruno não aparece para a Ana');
    }

    public function test_an_item_without_a_suggestion_and_the_personal_item_come_with_nulls(): void
    {
        $this->expense($this->casa, 200, '2026-12-03');
        PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'date' => '2026-12-12', 'category' => 'health']);

        foreach ($this->spendingAs($this->bruno)->json('items') as $item) {
            $this->assertNull($item['suggested_category'], $item['kind']);
            $this->assertNull($item['suggested_category_label'], $item['kind']);
        }
    }

    public function test_a_suggestion_that_is_no_longer_valid_comes_as_null(): void
    {
        $this->expense($this->casa, 200, '2026-12-03')->update(['suggested_category' => 'categoria-removida']);

        $item = $this->spendingAs($this->bruno)->json('items.0');
        $this->assertNull($item['suggested_category']);
        $this->assertNull($item['suggested_category_label']);
        $this->assertNull($item['category']);
    }

    public function test_the_filters_narrow_the_response(): void
    {
        $this->ca01();

        $this->spendingAs($this->bruno, 'month=2026-12&origin=personal')->assertOk()->assertJsonPath('total', 50)->assertJsonPath('total_items', 1);
        $this->spendingAs($this->bruno, 'month=2026-12&origin=group:'.$this->casa->id)->assertOk()->assertJsonPath('total', 100);
        $this->spendingAs($this->bruno, 'month=2026-12&category=none')->assertOk()->assertJsonPath('total', 180);
        $this->spendingAs($this->bruno, 'month=2026-12&origin=personal&category=food')->assertOk()->assertJsonPath('total', 50);
    }

    public function test_an_origin_of_a_group_the_user_does_not_belong_to_is_just_empty(): void
    {
        $this->ca01();
        $stranger = Group::create(['name' => 'Alheio', 'created_by' => $this->ana->id]);
        $stranger->members()->attach($this->ana->id);
        $this->expense($stranger, 400, '2026-12-06');

        // Para o Bruno, o grupo alheio e um grupo que não existe respondem igual.
        $alheio = $this->spendingAs($this->bruno, 'month=2026-12&origin=group:'.$stranger->id)->assertOk();
        $missing = $this->spendingAs($this->bruno, 'month=2026-12&origin=group:999999')->assertOk();

        $this->assertSame($missing->json('message'), $alheio->json('message'));
        $alheio->assertJsonPath('total', 0)->assertJsonPath('items', []);
    }

    public function test_it_never_returns_another_users_data(): void
    {
        $this->ca01();
        PersonalExpense::factory()->create(['user_id' => $this->ana->id, 'description' => 'Segredo da Ana', 'date' => '2026-12-07', 'amount' => 999]);

        $response = $this->spendingAs($this->bruno)->assertOk();

        $response->assertJsonPath('total', 230);
        $this->assertStringNotContainsString('Segredo da Ana', $response->getContent());
    }

    public function test_the_month_is_required_and_must_be_well_formed(): void
    {
        foreach (['', 'month=', 'month=2026-13', 'month=12-2026', 'month=2026-1', 'month=abc', 'month=2026-12-01', 'month[]=2026-12'] as $query) {
            $this->spendingAs($this->bruno, $query)->assertStatus(422)->assertJsonValidationErrors('month');
        }
    }

    public function test_the_month_must_be_between_january_2020_and_the_current_month(): void
    {
        $this->spendingAs($this->bruno, 'month=2019-12')->assertStatus(422)->assertJsonValidationErrors('month');
        $this->spendingAs($this->bruno, 'month=2027-01')->assertStatus(422)->assertJsonValidationErrors('month');

        // As duas pontas da faixa passam.
        $this->spendingAs($this->bruno, 'month=2020-01')->assertOk();
        $this->spendingAs($this->bruno, 'month=2026-12')->assertOk();
    }

    public function test_paging_parameters_are_validated_and_applied(): void
    {
        foreach (range(1, 3) as $day) {
            PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'date' => "2026-12-0{$day}", 'amount' => 10]);
        }

        $this->spendingAs($this->bruno, 'month=2026-12&page=0')->assertStatus(422)->assertJsonValidationErrors('page');
        $this->spendingAs($this->bruno, 'month=2026-12&per_page=0')->assertStatus(422)->assertJsonValidationErrors('per_page');
        $this->spendingAs($this->bruno, 'month=2026-12&per_page=abc')->assertStatus(422)->assertJsonValidationErrors('per_page');

        $page = $this->spendingAs($this->bruno, 'month=2026-12&page=2&per_page=2')->assertOk();
        $page->assertJsonPath('page', 2)->assertJsonPath('per_page', 2)->assertJsonPath('total_items', 3)->assertJsonPath('total', 30);
        $this->assertCount(1, $page->json('items'));

        // Acima do teto da página o serviço limita, sem erro; só número absurdo é 422 (teste abaixo).
        $this->spendingAs($this->bruno, 'month=2026-12&per_page=1000')->assertOk()->assertJsonPath('per_page', 100);
    }

    public function test_absurdly_large_paging_numbers_are_a_422_not_a_server_error(): void
    {
        $this->spendingAs($this->bruno, 'month=2026-12&page=9223372036854775807')->assertStatus(422)->assertJsonValidationErrors('page');
        $this->spendingAs($this->bruno, 'month=2026-12&per_page=9223372036854775807')->assertStatus(422)->assertJsonValidationErrors('per_page');
        $this->spendingAs($this->bruno, 'month=2026-12&page=100000&per_page=100')->assertOk();
    }

    public function test_an_empty_month_is_a_zeroed_response_not_an_error(): void
    {
        $this->spendingAs($this->bruno, 'month=2026-11')->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('items', [])
            ->assertJsonPath('by_category', [])
            ->assertJsonPath('origins', []);
    }

    // --- limitador por usuário -------------------------------------------------
    // Mesmo raciocínio do `overview`: o ThrottleRequests roda antes do jwt.auth, então a proteção contra
    // contar chamada sem token está no próprio limitador. Com "agora" congelado a janela não vira.

    public function test_the_route_declares_the_per_user_throttle(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())
            ->first(fn ($route) => $route->uri() === 'api/me/spending' && in_array('GET', $route->methods(), true));

        $this->assertContains('throttle:spending', $route->gatherMiddleware());
        $this->assertContains('jwt.auth', $route->gatherMiddleware());
    }

    public function test_the_31st_call_of_the_same_user_within_a_minute_gets_429(): void
    {
        foreach (range(1, 30) as $call) {
            $this->spendingAs($this->bruno)->assertOk();
        }

        $this->spendingAs($this->bruno)->assertStatus(429);
    }

    public function test_another_user_is_not_affected_by_the_limit_of_someone_else(): void
    {
        foreach (range(1, 31) as $call) {
            $this->spendingAs($this->bruno);
        }

        $this->spendingAs($this->ana)->assertOk();
    }

    public function test_calls_without_a_valid_token_do_not_consume_the_spending_limit(): void
    {
        foreach (range(1, 31) as $call) {
            $this->getJson('/api/me/spending?month=2026-12')->assertStatus(401);
        }
    }

    public function test_the_spending_limit_does_not_bind_other_routes_nor_the_overview(): void
    {
        foreach (range(1, 31) as $call) {
            $this->spendingAs($this->bruno);
        }

        $this->withToken(auth('api')->login($this->bruno))->getJson('/api/me')->assertOk();
        $this->withToken(auth('api')->login($this->bruno))->getJson('/api/me/overview')->assertOk();
    }
}
