<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * TASK-768 (feature 20261211-categoria-sugerida-da-despesa, plan §2): `suggested_category` no cadastro
 * (`POST /api/expenses`) e na edição (`PUT /api/expenses/{id}`). CA-01, CA-02 e CA-09.
 */
class ExpenseSuggestedCategoryApiTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;

    private Group $group;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-08-15 12:00:00');

        $this->owner = User::factory()->create();
        $this->group = Group::create(['name' => 'Grupo de teste']);
        $this->group->members()->attach($this->owner->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function token(): string
    {
        return auth('api')->login($this->owner);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'date_payment' => '2026-08-15',
            'description' => 'Mercado',
            'expense_type' => 'IN_CASH',
            'installments' => 1,
            'total_value' => 100,
            'group_id' => $this->group->id,
            'user_creator_id' => $this->owner->id,
            'user_payer_id' => $this->owner->id,
            'payers' => [$this->owner->id],
        ], $overrides);
    }

    private function expense(?string $suggested = null): Expense
    {
        $expense = Expense::create([
            'create_date' => now(),
            'date_payment' => '2026-08-15',
            'description' => 'Mercado',
            'expense_type' => 'IN_CASH',
            'installments' => 1,
            'total_value' => 100,
            'group_id' => $this->group->id,
            'user_creator_id' => $this->owner->id,
            'user_payer_id' => $this->owner->id,
            'deleted' => false,
            'suggested_category' => $suggested,
        ]);
        $expense->payers()->sync([$this->owner->id]);
        $expense->quotas()->create(['date_expected' => '2026-08-15', 'number' => 1, 'paid' => false, 'value_quota' => 100]);

        return $expense;
    }

    // --- cadastro --------------------------------------------------------

    public function test_create_with_a_suggested_category_saves_it(): void
    {
        $this->withToken($this->token())->postJson('/api/expenses', $this->payload(['suggested_category' => 'food']))
            ->assertStatus(201);

        $this->assertDatabaseHas('ex_expenses', ['group_id' => $this->group->id, 'suggested_category' => 'food']);
    }

    public function test_create_without_the_field_or_with_null_or_empty_leaves_it_null(): void
    {
        foreach ([[], ['suggested_category' => null], ['suggested_category' => '']] as $i => $extra) {
            $this->withToken($this->token())
                ->postJson('/api/expenses', $this->payload($extra + ['description' => "Despesa {$i}"]))
                ->assertStatus(201);

            $this->assertNull(Expense::where('description', "Despesa {$i}")->firstOrFail()->suggested_category);
        }
    }

    public function test_create_with_a_category_outside_the_list_is_422_and_saves_nothing(): void
    {
        $this->withToken($this->token())->postJson('/api/expenses', $this->payload(['suggested_category' => 'viagem']))
            ->assertStatus(422)
            ->assertJsonPath('errors.suggested_category.0', 'Escolha uma categoria da lista.');

        $this->assertDatabaseMissing('ex_expenses', ['group_id' => $this->group->id]);
    }

    public function test_create_accepts_each_of_the_six_categories(): void
    {
        foreach (['food', 'housing', 'transport', 'health', 'leisure', 'other'] as $key) {
            $this->withToken($this->token())
                ->postJson('/api/expenses', $this->payload(['suggested_category' => $key, 'description' => "Cat {$key}"]))
                ->assertStatus(201);

            $this->assertSame($key, Expense::where('description', "Cat {$key}")->firstOrFail()->suggested_category);
        }
    }

    // --- edição ----------------------------------------------------------

    public function test_update_changes_the_suggested_category_and_show_returns_it(): void
    {
        $expense = $this->expense('food');

        $this->withToken($this->token())->putJson("/api/expenses/{$expense->id}", ['suggested_category' => 'leisure'])
            ->assertStatus(200);

        $this->assertSame('leisure', $expense->fresh()->suggested_category);

        $this->withToken($this->token())->getJson("/api/expenses/{$expense->id}")
            ->assertStatus(200)
            ->assertJsonPath('suggested_category', 'leisure');
    }

    public function test_update_with_null_clears_it(): void
    {
        $expense = $this->expense('food');

        $this->withToken($this->token())->putJson("/api/expenses/{$expense->id}", ['suggested_category' => null])
            ->assertStatus(200);

        $this->assertNull($expense->fresh()->suggested_category);
    }

    public function test_update_without_the_field_keeps_the_suggestion(): void
    {
        $expense = $this->expense('food');

        $this->withToken($this->token())->putJson("/api/expenses/{$expense->id}", ['description' => 'Novo nome'])
            ->assertStatus(200);

        $this->assertSame('food', $expense->fresh()->suggested_category);
        $this->assertSame('Novo nome', $expense->fresh()->description);
    }

    public function test_update_with_a_category_outside_the_list_is_422_and_keeps_the_old_one(): void
    {
        $expense = $this->expense('food');

        $this->withToken($this->token())->putJson("/api/expenses/{$expense->id}", ['suggested_category' => 'viagem'])
            ->assertStatus(422)
            ->assertJsonPath('errors.suggested_category.0', 'Escolha uma categoria da lista.');

        $this->assertSame('food', $expense->fresh()->suggested_category);
    }
}
