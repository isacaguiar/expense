<?php

namespace Tests\Feature;

use App\Models\Quota;
use App\Models\QuotaPrepayment;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/**
 * TASK-694 (feature 20261129-adiantamento-de-parcela, plan §4): `unpay` e `undoPurchase` não passam por
 * cima de um adiantamento aceito ou pendente de ciclo decidível, e a exclusão da despesa segue barrada.
 */
class PrepaymentLocksPaymentTest extends TestCase
{
    use BuildsPrepaymentScenarios;
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function prepay($group, $creditor, $debtor, $expense, Quota $quota, string $state = 'pending'): QuotaPrepayment
    {
        $factory = QuotaPrepayment::factory();
        if ($state !== 'pending') {
            $factory = $factory->{$state}();
        }

        return $factory->create([
            'group_id' => $group->id, 'expense_id' => $expense->id, 'quota_id' => $quota->id,
            'user_id' => $debtor->id, 'creditor_id' => $creditor->id,
            'cycle_start' => $quota->date_expected->copy()->startOfMonth()->toDateString(),
        ]);
    }

    private function unpay($creditor, $expense, int $cyclesAgo = 0)
    {
        return $this->withToken(auth('api')->login($creditor))
            ->postJson("/api/expenses/{$expense->id}/unpay", ['cycles_ago' => $cyclesAgo]);
    }

    private function undoPurchase($creditor, $expense)
    {
        return $this->withToken(auth('api')->login($creditor))
            ->postJson("/api/expenses/{$expense->id}/undo-purchase");
    }

    public function test_unpay_is_refused_with_an_accepted_prepayment(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->prepay($group, $creditor, $debtor, $expense, $quota, 'accepted');

        $this->unpay($creditor, $expense)->assertStatus(422)
            ->assertJsonPath('error', 'Esta parcela tem adiantamento e não pode ser alterada.');
        $this->assertTrue($quota->fresh()->paid);
    }

    public function test_unpay_is_refused_with_a_pending_prepayment_of_an_open_cycle(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->prepay($group, $creditor, $debtor, $expense, $quota);

        $this->unpay($creditor, $expense)->assertStatus(422);
        $this->assertTrue($quota->fresh()->paid);
    }

    public function test_unpay_works_with_a_refused_or_withdrawn_prepayment(): void
    {
        foreach (['refused', 'withdrawn'] as $state) {
            [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
            $this->prepay($group, $creditor, $debtor, $expense, $quota, $state);

            $this->unpay($creditor, $expense)->assertOk();
            $this->assertFalse($quota->fresh()->paid, $state);
        }
    }

    public function test_unpay_works_with_a_pending_prepayment_whose_cycle_stopped_deciding(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->prepay($group, $creditor, $debtor, $expense, $quota);
        $this->closeCycleManually($group, '2026-08-01', '2026-08-31');

        $this->unpay($creditor, $expense)->assertOk();
        $this->assertFalse($quota->fresh()->paid, 'o pendente expirou: não trava');
    }

    public function test_unpay_only_looks_at_the_prepayments_of_that_quota(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario(['2026-08-10', '2026-07-10']);
        $this->prepay($group, $creditor, $debtor, $expense, $quota, 'accepted');

        $this->unpay($creditor, $expense, 1)->assertOk();
        $this->assertFalse($expense->quotas()->where('number', 2)->first()->paid, 'a parcela de julho, sem adiantamento, foi desfeita');
        $this->assertTrue($quota->fresh()->paid, 'a de agosto, com adiantamento, segue paga');
    }

    public function test_undo_purchase_is_refused_when_any_installment_has_a_blocking_prepayment(): void
    {
        [$group, $creditor, $debtor, , $expense, $first] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);
        $future = $expense->quotas()->where('number', 2)->first();
        $this->prepay($group, $creditor, $debtor, $expense, $future, 'accepted');

        $this->undoPurchase($creditor, $expense)->assertStatus(422)
            ->assertJsonPath('error', 'Esta compra tem parcela com adiantamento e não pode ser desfeita.');
        $this->assertTrue($first->fresh()->paid);
        $this->assertTrue($future->fresh()->paid);
    }

    public function test_undo_purchase_is_refused_with_a_pending_prepayment(): void
    {
        [$group, $creditor, $debtor, , $expense, $first] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);
        $this->prepay($group, $creditor, $debtor, $expense, $first);

        $this->undoPurchase($creditor, $expense)->assertStatus(422);
        $this->assertTrue($first->fresh()->paid);
    }

    public function test_undo_purchase_works_with_a_refused_or_withdrawn_prepayment(): void
    {
        foreach (['refused', 'withdrawn'] as $state) {
            [$group, $creditor, $debtor, , $expense, $first] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);
            $this->prepay($group, $creditor, $debtor, $expense, $first, $state);

            $this->undoPurchase($creditor, $expense)->assertOk();
            $this->assertFalse($first->fresh()->paid, $state);
        }
    }

    public function test_undo_purchase_works_without_any_prepayment(): void
    {
        [, $creditor, , , $expense, $first] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);

        $this->undoPurchase($creditor, $expense)->assertOk();
        $this->assertFalse($first->fresh()->paid);
    }

    public function test_deleting_an_expense_with_a_prepayment_stays_refused(): void
    {
        foreach (['accepted', 'pending'] as $state) {
            [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
            $this->prepay($group, $creditor, $debtor, $expense, $quota, $state);

            $this->withToken(auth('api')->login($creditor))
                ->deleteJson("/api/expenses/{$expense->id}")
                ->assertStatus(422);
            $this->assertFalse((bool) $expense->fresh()->deleted, $state);
        }
    }
}
