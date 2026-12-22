<?php

namespace Tests\Feature;

use App\Exceptions\PrepaymentRefused;
use App\Models\Quota;
use App\Models\QuotaPrepayment;
use App\Services\QuotaPayoffService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/** TASK-969 (plan §3): envio atômico do lote da quitação. "Agora" é 19/08/2026. */
class QuotaPayoffServiceSubmitTest extends TestCase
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
        QuotaPrepayment::flushEventListeners();

        parent::tearDown();
    }

    private function service(): QuotaPayoffService
    {
        return app(QuotaPayoffService::class);
    }

    private function proof(int $groupId, string $name = 'a.jpg'): string
    {
        $path = "comprovantes/{$groupId}/{$name}";
        Storage::disk('local')->put($path, 'x');

        return $path;
    }

    public function test_submit_creates_one_row_per_quota_with_the_same_batch_and_proof(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $path = $this->proof($group->id);

        $result = $this->service()->submit($expense, $debtor->id, $debtor->id, $path, 'tudo');

        $this->assertCount(3, $result['prepayments']);
        $this->assertSame(150.0, $result['total']);
        $this->assertFalse($result['resent']);

        $rows = QuotaPrepayment::where('batch_id', $result['batchId'])->orderBy('quota_id')->get();
        $this->assertCount(3, $rows);
        $this->assertSame([2, 3, 4], $rows->map(fn ($r) => Quota::find($r->quota_id)->number)->all());
        $this->assertSame([$path], $rows->pluck('proof_path')->unique()->all());
        $this->assertSame([$debtor->id], $rows->pluck('sent_by')->unique()->all());
        $this->assertSame([$creditor->id], $rows->pluck('creditor_id')->unique()->all());
        $this->assertSame(['tudo'], $rows->pluck('note')->unique()->all());
        $this->assertCount(1, $rows->pluck('sent_at')->map->toDateTimeString()->unique());
        $this->assertSame([QuotaPrepayment::STATUS_PENDING], $rows->map->status()->unique()->all());
        $this->assertSame(['2026-08-01', '2026-09-01', '2026-10-01'], $rows->pluck('cycle_start')->map->toDateString()->all());
    }

    public function test_a_failure_on_one_quota_writes_nothing(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $path = $this->proof($group->id);
        $created = 0;
        QuotaPrepayment::creating(function () use (&$created) {
            if (++$created === 2) {
                throw new \RuntimeException('falha simulada');
            }
        });

        try {
            $this->service()->submit($expense, $debtor->id, $debtor->id, $path, null);
            $this->fail('esperava falha');
        } catch (\RuntimeException $e) {
            $this->assertSame('falha simulada', $e->getMessage());
        }

        $this->assertSame(0, QuotaPrepayment::count());
    }

    public function test_someone_who_cannot_send_gets_403_before_any_quota_lookup(): void
    {
        [$group, , $debtor, $other, $expense] = $this->prepaymentScenario(self::FOUR, paid: false);

        try {
            $this->service()->submit($expense, $debtor->id, $other->id, $this->proof($group->id), null);
            $this->fail('esperava 403');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertSame(0, QuotaPrepayment::count());
    }

    public function test_the_responsible_can_send_for_the_debtor(): void
    {
        [$group, , $debtor, $other, $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->linkResponsible($group, $debtor, $other);

        $result = $this->service()->submit($expense, $debtor->id, $other->id, $this->proof($group->id), null);

        $this->assertSame([$other->id], $result['prepayments']->pluck('sent_by')->unique()->all());
        $this->assertSame([$debtor->id], $result['prepayments']->pluck('user_id')->unique()->all());
    }

    public function test_resend_reuses_a_refused_row_and_releases_the_old_batch(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $first = $this->service()->submit($expense, $debtor->id, $debtor->id, $this->proof($group->id, 'old.jpg'), null);
        QuotaPrepayment::where('batch_id', $first['batchId'])->update(['refused_at' => now(), 'refusal_reason' => 'não bate']);

        $second = $this->service()->submit($expense, $debtor->id, $debtor->id, $newPath = $this->proof($group->id, 'new.jpg'), null);

        $this->assertTrue($second['resent']);
        $this->assertNotSame($first['batchId'], $second['batchId']);
        $this->assertSame(3, QuotaPrepayment::count());
        $rows = QuotaPrepayment::all();
        $this->assertSame([$second['batchId']], $rows->pluck('batch_id')->unique()->all());
        $this->assertSame([$newPath], $rows->pluck('proof_path')->unique()->all());
        $this->assertSame([null], $rows->pluck('refused_at')->unique()->all());
        $this->assertSame([null], $rows->pluck('refusal_reason')->unique()->all());
        Storage::disk('local')->assertMissing("comprovantes/{$group->id}/old.jpg");
        Storage::disk('local')->assertExists($newPath);
    }

    public function test_a_second_submit_while_pending_is_refused_and_keeps_the_batch(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $first = $this->service()->submit($expense, $debtor->id, $debtor->id, $this->proof($group->id), null);

        $this->expectException(PrepaymentRefused::class);
        try {
            $this->service()->submit($expense, $debtor->id, $debtor->id, $this->proof($group->id, 'b.jpg'), null);
        } finally {
            $this->assertSame([$first['batchId']], QuotaPrepayment::pluck('batch_id')->unique()->all());
        }
    }

    public function test_only_the_open_quotas_are_sent_when_one_was_prepaid_individually(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $quota = $expense->quotas()->where('number', 2)->first();
        QuotaPrepayment::factory()->create([
            'group_id' => $group->id, 'expense_id' => $expense->id, 'quota_id' => $quota->id,
            'user_id' => $debtor->id, 'creditor_id' => $expense->user_payer_id, 'sent_by' => $debtor->id,
            'cycle_start' => '2026-08-01', 'accepted_at' => now(),
        ]);

        $result = $this->service()->submit($expense, $debtor->id, $debtor->id, $this->proof($group->id), null);

        $this->assertSame(100.0, $result['total']);
        $this->assertCount(2, $result['prepayments']);
        $this->assertNull(QuotaPrepayment::where('quota_id', $quota->id)->first()->batch_id);
    }
}
