<?php

namespace Tests\Feature;

use App\Exceptions\PrepaymentRefused;
use App\Models\QuotaPrepayment;
use App\Services\CycleSummaryService;
use App\Services\QuotaPayoffService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/** TASK-970 (plan §3): o credor aceita ou recusa o lote com uma decisão (D5, D6-B). "Agora" é 19/08/2026. */
class QuotaPayoffServiceDecideTest extends TestCase
{
    use BuildsPrepaymentScenarios;
    use DatabaseTransactions;

    private const FOUR = ['2026-07-10', '2026-08-10', '2026-09-10', '2026-10-10'];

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

    private function service(): QuotaPayoffService
    {
        return app(QuotaPayoffService::class);
    }

    /** Cenário com o lote já enviado (parcelas 2 a 4). */
    private function submitted(): array
    {
        [$group, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $path = "comprovantes/{$group->id}/a.jpg";
        Storage::disk('local')->put($path, 'x');
        $this->service()->submit($expense, $debtor->id, $debtor->id, $path, null);

        return [$group, $creditor, $debtor, $other, $expense];
    }

    private function assertHttp(int $status, callable $action): void
    {
        try {
            $action();
            $this->fail("esperava HTTP {$status}");
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    public function test_accept_decides_every_row_with_one_decision_and_compute_discounts_each(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->submitted();

        $summary = app(CycleSummaryService::class);
        $august = [Carbon::parse('2026-08-01'), Carbon::parse('2026-08-31')];
        $before = json_encode($summary->compute($group, ...$august)['balances']);

        $result = $this->service()->accept($expense, $debtor->id, $creditor->id);

        $this->assertCount(3, $result['decided']);
        $this->assertSame(0, $result['expired']);
        $this->assertNotSame($before, json_encode($summary->compute($group->fresh(), ...$august)['balances']));
        $rows = QuotaPrepayment::all();
        $this->assertSame([QuotaPrepayment::STATUS_ACCEPTED], $rows->map->status()->unique()->all());
        $this->assertCount(1, $rows->pluck('accepted_at')->map->toDateTimeString()->unique());

        $this->assertStringContainsString('prepaid', json_encode($summary->compute($group->fresh(), ...$august)));
    }

    public function test_accept_does_not_touch_sent_at(): void
    {
        [, $creditor, $debtor, , $expense] = $this->submitted();
        $before = QuotaPrepayment::pluck('sent_at', 'id')->map->toDateTimeString();

        $this->service()->accept($expense, $debtor->id, $creditor->id);

        $this->assertEquals($before, QuotaPrepayment::pluck('sent_at', 'id')->map->toDateTimeString());
    }

    public function test_rows_of_a_cycle_that_closed_stay_expired_and_the_rest_is_decided(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->submitted();
        $this->closeCycleManually($group, '2026-09-01', '2026-09-30');

        $result = $this->service()->accept($expense, $debtor->id, $creditor->id);

        $this->assertCount(2, $result['decided']);
        $this->assertSame(1, $result['expired']);
        $september = QuotaPrepayment::where('cycle_start', '2026-09-01')->first();
        $this->assertNull($september->accepted_at);
        $this->assertSame('expired', $this->prepayments()->statusFor($september, $group));
    }

    private function prepayments(): \App\Services\QuotaPrepaymentService
    {
        return app(\App\Services\QuotaPrepaymentService::class);
    }

    public function test_no_decidable_row_is_refused_with_422(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->submitted();
        $this->closeCycleManually($group, '2026-08-01', '2026-08-31');
        $this->closeCycleManually($group, '2026-09-01', '2026-09-30');
        $this->closeCycleManually($group, '2026-10-01', '2026-10-31');

        $this->expectException(PrepaymentRefused::class);
        $this->service()->accept($expense, $debtor->id, $creditor->id);
    }

    public function test_only_the_creditor_decides(): void
    {
        [, , $debtor, , $expense] = $this->submitted();

        $this->assertHttp(403, fn () => $this->service()->accept($expense, $debtor->id, $debtor->id));
        $this->assertHttp(403, fn () => $this->service()->refuse($expense, $debtor->id, $debtor->id));
        $this->assertSame([QuotaPrepayment::STATUS_PENDING], QuotaPrepayment::all()->map->status()->unique()->all());
    }

    public function test_no_batch_gives_404(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);

        $this->assertHttp(404, fn () => $this->service()->accept($expense, $debtor->id, $creditor->id));
    }

    public function test_a_decided_batch_cannot_be_decided_again(): void
    {
        [, $creditor, $debtor, , $expense] = $this->submitted();
        $this->service()->accept($expense, $debtor->id, $creditor->id);

        $this->expectException(PrepaymentRefused::class);
        $this->service()->refuse($expense, $debtor->id, $creditor->id);
    }

    public function test_refuse_returns_the_quotas_to_the_settlement_and_allows_resending(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->submitted();

        $result = $this->service()->refuse($expense, $debtor->id, $creditor->id, 'não recebi');

        $this->assertCount(3, $result['decided']);
        $rows = QuotaPrepayment::all();
        $this->assertSame([QuotaPrepayment::STATUS_REFUSED], $rows->map->status()->unique()->all());
        $this->assertSame(['não recebi'], $rows->pluck('refusal_reason')->unique()->all());

        $quote = $this->service()->quote($expense, $debtor->id, $debtor->id);
        $this->assertSame(3, $quote['count']);

        $path = "comprovantes/{$group->id}/b.jpg";
        Storage::disk('local')->put($path, 'x');
        $again = $this->service()->submit($expense, $debtor->id, $debtor->id, $path, null);
        $this->assertTrue($again['resent']);
    }

    public function test_a_deleted_expense_is_refused(): void
    {
        [, $creditor, $debtor, , $expense] = $this->submitted();
        $expense->update(['deleted' => true]);

        $this->expectException(PrepaymentRefused::class);
        $this->service()->accept($expense->fresh(), $debtor->id, $creditor->id);
    }
}
