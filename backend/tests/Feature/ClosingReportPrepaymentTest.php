<?php

namespace Tests\Feature;

use App\Models\QuotaPrepayment;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/**
 * TASK-693 (feature 20261129-adiantamento-de-parcela, plan §3): o Relatório de Fechamento, pela rota real,
 * reconcilia com `settlements` num ciclo com adiantamento aceito.
 */
class ClosingReportPrepaymentTest extends TestCase
{
    use BuildsPrepaymentScenarios;
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function report($group, $user): array
    {
        return $this->withToken(auth('api')->login($user))
            ->getJson("/api/groups/{$group->id}/expenses/closing-report?cycle_start=2026-08-01")
            ->assertOk()
            ->json();
    }

    public function test_an_accepted_prepayment_reconciles_the_report_with_the_settlements(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $group->members()->detach();
        $group->members()->attach([$creditor->id, $debtor->id]);
        QuotaPrepayment::factory()->accepted()->create([
            'group_id' => $group->id, 'expense_id' => $expense->id, 'quota_id' => $quota->id,
            'user_id' => $debtor->id, 'creditor_id' => $creditor->id, 'amount' => 20,
        ]);

        $report = $this->report($group, $creditor);

        $this->assertCount(1, $report['settlements']);
        $this->assertSame($debtor->id, $report['settlements'][0]['from_user_id']);
        $this->assertSame($creditor->id, $report['settlements'][0]['to_user_id']);
        $this->assertEquals(30, $report['settlements'][0]['amount']);
        $row = collect($report['creditors'])->firstWhere('creditor.id', $creditor->id);
        $this->assertEquals(100, $row['advanced_total']);
        $this->assertCount(1, $row['debtors']);
        $this->assertSame($debtor->id, $row['debtors'][0]['id']);
        $this->assertEquals(30, $row['debtors'][0]['amount']);
        $this->assertEquals($report['settlements'][0]['amount'], $row['debtors'][0]['amount'], 'o relatório e o acerto dizem o mesmo valor');
    }

    public function test_a_fully_prepaid_pair_leaves_both_the_report_and_the_settlements(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        QuotaPrepayment::factory()->accepted()->create([
            'group_id' => $group->id, 'expense_id' => $expense->id, 'quota_id' => $quota->id,
            'user_id' => $debtor->id, 'creditor_id' => $creditor->id, 'amount' => 50,
        ]);

        $report = $this->report($group, $creditor);

        $this->assertSame([], $report['settlements']);
        $row = collect($report['creditors'])->firstWhere('creditor.id', $creditor->id);
        $this->assertSame([], $row['debtors']);
        $this->assertEquals(100, $row['advanced_total']);
    }

    public function test_a_pending_prepayment_does_not_change_the_report(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $baseline = $this->report($group, $creditor);
        QuotaPrepayment::factory()->create([
            'group_id' => $group->id, 'expense_id' => $expense->id, 'quota_id' => $quota->id,
            'user_id' => $debtor->id, 'creditor_id' => $creditor->id, 'amount' => 50,
        ]);

        $this->assertSame($baseline, $this->report($group, $creditor));
    }
}
