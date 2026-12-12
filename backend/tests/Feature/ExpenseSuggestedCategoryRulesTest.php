<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\QuotaPrepayment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/**
 * TASK-770 (feature 20261211-categoria-sugerida-da-despesa, plan §2, D1-C): a categoria sugerida segue as regras
 * que a edição da despesa já tem. Estes testes **não pedem código novo**: fixam o comportamento para ninguém
 * abrir uma exceção sem decidir (CA-07 e CA-08).
 */
class ExpenseSuggestedCategoryRulesTest extends TestCase
{
    use BuildsPrepaymentScenarios;
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function edit(User $user, Expense $expense, array $payload)
    {
        return $this->withToken(auth('api')->login($user))->putJson("/api/expenses/{$expense->id}", $payload);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function expenseOf(User $creator, Group $group, array $overrides = []): Expense
    {
        $expense = Expense::create(array_merge([
            'create_date' => now(),
            'date_payment' => '2026-06-05',
            'description' => 'Aluguel',
            'expense_type' => 'IN_CASH',
            'installments' => 1,
            'total_value' => 500,
            'group_id' => $group->id,
            'user_creator_id' => $creator->id,
            'user_payer_id' => $creator->id,
            'deleted' => false,
            'suggested_category' => 'housing',
        ], $overrides));
        $expense->payers()->sync([$creator->id]);
        $expense->quotas()->create(['date_expected' => $expense->date_payment, 'number' => 1, 'paid' => false, 'value_quota' => 500]);

        return $expense;
    }

    private function groupWith(User ...$members): Group
    {
        $group = Group::create(['name' => 'Grupo de teste']);
        $group->members()->attach(array_map(fn (User $user) => $user->id, $members));

        return $group;
    }

    public function test_changing_the_suggestion_of_an_expense_in_a_closed_competence_is_refused(): void
    {
        Carbon::setTestNow('2026-08-19');
        $owner = User::factory()->create();
        $expense = $this->expenseOf($owner, $this->groupWith($owner));

        $this->edit($owner, $expense, ['suggested_category' => 'leisure'])
            ->assertStatus(422)
            ->assertJsonPath('error', 'Não é possível alterar dados de uma competência já fechada.');

        $this->assertSame('housing', $expense->fresh()->suggested_category);
    }

    public function test_the_suggestion_of_an_expense_in_an_open_competence_can_change(): void
    {
        Carbon::setTestNow('2026-08-19');
        $owner = User::factory()->create();
        $expense = $this->expenseOf($owner, $this->groupWith($owner), ['date_payment' => '2026-08-10']);

        $this->edit($owner, $expense, ['suggested_category' => 'leisure'])->assertOk();

        $this->assertSame('leisure', $expense->fresh()->suggested_category);
    }

    public function test_the_suggestion_of_a_fixed_expense_still_changes_after_the_cycle_is_closed(): void
    {
        Carbon::setTestNow('2026-08-19');
        $owner = User::factory()->create();
        $expense = $this->expenseOf($owner, $this->groupWith($owner), ['expense_type' => 'FIXED']);

        $this->edit($owner, $expense, ['suggested_category' => 'leisure'])->assertOk();

        $this->assertSame('leisure', $expense->fresh()->suggested_category);
    }

    public function test_a_member_who_is_neither_creator_nor_payer_cannot_change_it(): void
    {
        Carbon::setTestNow('2026-08-19');
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $expense = $this->expenseOf($owner, $this->groupWith($owner, $other), ['date_payment' => '2026-08-10']);
        $expense->payers()->sync([$owner->id, $other->id]);

        $this->edit($other, $expense, ['suggested_category' => 'leisure'])->assertStatus(403);

        $this->assertSame('housing', $expense->fresh()->suggested_category);
    }

    public function test_the_payer_who_is_not_the_creator_can_change_it(): void
    {
        Carbon::setTestNow('2026-08-19');
        $creator = User::factory()->create();
        $payer = User::factory()->create();
        $expense = $this->expenseOf($creator, $this->groupWith($creator, $payer), ['date_payment' => '2026-08-10', 'user_payer_id' => $payer->id]);

        $this->edit($payer, $expense, ['suggested_category' => 'leisure'])->assertOk();

        $this->assertSame('leisure', $expense->fresh()->suggested_category);
    }

    public function test_an_accepted_prepayment_does_not_lock_the_suggestion(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        QuotaPrepayment::factory()->accepted()->create([
            'group_id' => $group->id, 'expense_id' => $expense->id, 'quota_id' => $quota->id,
            'user_id' => $debtor->id, 'creditor_id' => $creditor->id,
            'cycle_start' => $quota->date_expected->copy()->startOfMonth()->toDateString(),
        ]);

        $this->edit($creditor, $expense, ['suggested_category' => 'food'])->assertOk();

        $this->assertSame('food', $expense->fresh()->suggested_category);
    }
}
