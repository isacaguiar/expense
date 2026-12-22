<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\User;
use App\Services\QuotaPayoffService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/**
 * TASK-975 (plan Â§3): a quitaÃ§Ã£o aceita em parcelas **nÃ£o pagas** reconcilia o acerto, o relatÃ³rio de
 * fechamento e o Painel, e o `pay()` do credor nÃ£o duplica o desconto. "Agora" Ã© 19/08/2026.
 *
 * CenÃ¡rio: credor e devedor, 4 parcelas (jul a out) de R$ 100,00, R$ 50,00 por parte. A de agosto estÃ¡ paga;
 * as de setembro e outubro, nÃ£o. A quitaÃ§Ã£o cobre as parcelas 2 a 4 (R$ 150,00).
 */
class PayoffReconciliationTest extends TestCase
{
    use BuildsPrepaymentScenarios;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array{0: Group, 1: User, 2: User, 3: Expense} */
    private function scenario(): array
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario(['2026-07-10', '2026-08-10', '2026-09-10', '2026-10-10'], paid: false);
        $group->members()->detach();
        $group->members()->attach([$creditor->id, $debtor->id]);
        $expense->quotas()->where('number', 2)->update(['paid' => true]);

        return [$group, $creditor, $debtor, $expense];
    }

    /** Três parcelas (ago a out), **nenhuma paga**: a de agosto, a do ciclo vigente, é a que o Painel mostra. */
    private function scenarioFromAugust(): array
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10', '2026-09-10', '2026-10-10'], paid: false);
        $group->members()->detach();
        $group->members()->attach([$creditor->id, $debtor->id]);

        return [$group, $creditor, $debtor, $expense];
    }

    private function payOff(Expense $expense, User $debtor, User $creditor, bool $accept = true): void
    {
        $path = "comprovantes/{$expense->group_id}/q.jpg";
        Storage::disk('local')->put($path, 'x');
        app(QuotaPayoffService::class)->submit($expense, $debtor->id, $debtor->id, $path, null);

        if ($accept) {
            app(QuotaPayoffService::class)->accept($expense, $debtor->id, $creditor->id);
        }
    }

    private function settlements(User $viewer, Group $group, int $cyclesAgo): array
    {
        return $this->withToken(auth('api')->login($viewer))
            ->getJson("/api/groups/{$group->id}/expenses/summary?cycles_ago={$cyclesAgo}")->assertOk()->json('settlements');
    }

    private function report(User $viewer, Group $group, string $cycleStart): array
    {
        return $this->withToken(auth('api')->login($viewer))
            ->getJson("/api/groups/{$group->id}/expenses/closing-report?cycle_start={$cycleStart}")->assertOk()->json();
    }

    private function overview(User $viewer, Group $group): array
    {
        $response = $this->withToken(auth('api')->login($viewer))->getJson('/api/me/overview')->assertOk();

        return collect($response->json('groups'))->firstWhere('group.id', $group->id);
    }

    public function test_an_accepted_payoff_clears_the_settlement_of_every_covered_cycle_even_with_unpaid_quotas(): void
    {
        [$group, $creditor, $debtor, $expense] = $this->scenario();

        foreach ([0, -1, -2] as $cyclesAgo) {
            $this->assertEquals(50, $this->settlements($debtor, $group, $cyclesAgo)[0]['amount'], "antes, ciclo {$cyclesAgo}");
        }

        $this->payOff($expense, $debtor, $creditor);

        foreach ([0, -1, -2] as $cyclesAgo) {
            $this->assertSame([], $this->settlements($debtor, $group, $cyclesAgo), "depois, ciclo {$cyclesAgo}");
        }
    }

    public function test_pending_and_refused_payoff_change_nothing(): void
    {
        [$group, $creditor, $debtor, $expense] = $this->scenario();
        $this->payOff($expense, $debtor, $creditor, accept: false);

        $this->assertEquals(50, $this->settlements($debtor, $group, -1)[0]['amount'], 'pendente');

        app(QuotaPayoffService::class)->refuse($expense, $debtor->id, $creditor->id);
        $this->assertEquals(50, $this->settlements($debtor, $group, -1)[0]['amount'], 'recusada');
    }

    public function test_the_closing_report_and_the_settlements_agree(): void
    {
        [$group, $creditor, $debtor, $expense] = $this->scenario();
        $this->payOff($expense, $debtor, $creditor);

        // O relatório só existe para o ciclo vigente e os passados; os futuros cobertos já estão no teste do acerto.
        $report = $this->report($creditor, $group, '2026-08-01');

        $this->assertSame([], $report['settlements']);
        $row = collect($report['creditors'])->firstWhere('creditor.id', $creditor->id);
        $this->assertSame([], $row['debtors'] ?? []);
        $this->assertSame($this->settlements($creditor, $group, 0), $report['settlements'], 'o relatório e o acerto dizem o mesmo');
    }

    public function test_the_closing_report_keeps_the_part_of_a_quota_outside_the_payoff(): void
    {
        [$group, $creditor, $debtor, $expense] = $this->scenario();
        $this->payOff($expense, $debtor, $creditor);

        // A parcela 1 (julho) ficou fora da quitaÃ§Ã£o (ciclo fechado): o devedor segue devendo a dela.
        $report = $this->report($creditor, $group, '2026-07-01');

        $this->assertCount(1, $report['settlements']);
        $this->assertEquals(50, $report['settlements'][0]['amount']);
        $row = collect($report['creditors'])->firstWhere('creditor.id', $creditor->id);
        $this->assertEquals($report['settlements'][0]['amount'], $row['debtors'][0]['amount']);
    }

    public function test_the_panel_follows_the_settlement(): void
    {
        [$group, $creditor, $debtor, $expense] = $this->scenarioFromAugust();
        $before = $this->overview($debtor, $group);
        $this->assertEquals(50, $before['owe']['total']);

        $this->payOff($expense, $debtor, $creditor);
        $after = $this->overview($debtor, $group);

        $this->assertEquals(0, $after['owe']['total'], 'a parte da parcela de agosto, não paga, sai do que ele deve');
        $item = collect($after['my_items'])->firstWhere('expense_id', $expense->id);
        $this->assertEquals(0, $item['my_share']);
        $this->assertEquals(50, $item['my_share_prepaid']);
        $this->assertEquals(0, $this->overview($creditor, $group)['receive']['total']);
    }

    public function test_the_creditor_paying_a_quota_after_the_payoff_does_not_discount_twice(): void
    {
        [$group, $creditor, $debtor, $expense] = $this->scenarioFromAugust();
        $this->payOff($expense, $debtor, $creditor);
        $this->assertSame([], $this->settlements($debtor, $group, 0));

        $this->withToken(auth('api')->login($creditor))
            ->postJson("/api/expenses/{$expense->id}/pay", ['cycles_ago' => 0])->assertOk();

        $this->assertTrue((bool) $expense->quotas()->where('number', 1)->value('paid'));
        $this->assertSame([], $this->settlements($debtor, $group, 0), 'segue em zero, não negativo');
        $this->assertSame([], $this->settlements($creditor, $group, -1));
        $this->assertEquals(0, $this->overview($debtor, $group)['owe']['total']);
    }
}
