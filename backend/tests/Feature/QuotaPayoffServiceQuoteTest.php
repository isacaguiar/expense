<?php

namespace Tests\Feature;

use App\Exceptions\PrepaymentRefused;
use App\Models\Quota;
use App\Models\QuotaPrepayment;
use App\Models\SettlementConfirmation;
use App\Models\User;
use App\Services\QuotaPayoffService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/**
 * TASK-968 (feature 20261222-quitacao-antecipada-despesa-parcelada, plan §2): elegibilidade e cotação da
 * quitação. "Agora" é 19/08/2026 (ciclo vigente = agosto, fecha no fim do mês).
 */
class QuotaPayoffServiceQuoteTest extends TestCase
{
    use BuildsPrepaymentScenarios;
    use DatabaseTransactions;

    /** Seis parcelas mensais: abril a setembro; só as de agosto em diante estão no ciclo vigente ou depois. */
    private const SIX = ['2026-04-10', '2026-05-10', '2026-06-10', '2026-07-10', '2026-08-10', '2026-09-10'];

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function service(): QuotaPayoffService
    {
        return app(QuotaPayoffService::class);
    }

    private function numbers(array $quote): array
    {
        return array_column($quote['quotas'], 'number');
    }

    private function prepay(Quota $quota, User $debtor, string $state = 'pending'): QuotaPrepayment
    {
        $attributes = match ($state) {
            'accepted' => ['accepted_at' => now()],
            'refused' => ['refused_at' => now()],
            'withdrawn' => ['withdrawn_at' => now()],
            default => [],
        };

        return QuotaPrepayment::factory()->create([
            'group_id' => $quota->expense->group_id,
            'expense_id' => $quota->expense_id,
            'quota_id' => $quota->id,
            'user_id' => $debtor->id,
            'creditor_id' => $quota->expense->user_payer_id,
            'sent_by' => $debtor->id,
            'cycle_start' => Carbon::parse($quota->date_expected)->startOfMonth()->toDateString(),
        ] + $attributes);
    }

    public function test_the_quote_lists_the_current_cycle_quota_onwards(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(self::SIX, paid: false);

        $quote = $this->service()->quote($expense, $debtor->id, $debtor->id);

        $this->assertSame([5, 6], $this->numbers($quote));
        $this->assertSame(2, $quote['count']);
        $this->assertSame(100.0, $quote['total']);
        $this->assertSame([], $quote['excluded']);
        $this->assertSame('2026-08-01', $quote['quotas'][0]['cycleStart']);
        $this->assertFalse($quote['quotas'][0]['paid']);
    }

    public function test_the_quote_from_the_third_quota_includes_it_and_the_next_ones(): void
    {
        Carbon::setTestNow('2026-06-19');
        [, , $debtor, , $expense] = $this->prepaymentScenario(self::SIX, paid: false);
        Carbon::setTestNow('2026-06-19');

        $quote = $this->service()->quote($expense, $debtor->id, $debtor->id);

        $this->assertSame([3, 4, 5, 6], $this->numbers($quote));
        $this->assertSame(200.0, $quote['total']);
    }

    public function test_a_paid_quota_still_enters_and_is_flagged(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(self::SIX, paid: false);
        $expense->quotas()->where('number', 5)->update(['paid' => true]);

        $quote = $this->service()->quote($expense, $debtor->id, $debtor->id);

        $this->assertSame([5, 6], $this->numbers($quote));
        $this->assertTrue($quote['quotas'][0]['paid']);
    }

    public function test_born_paid_quota_stays_out(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(self::SIX, paid: false);
        $expense->quotas()->where('number', 5)->update(['born_paid' => true]);

        $this->assertSame([6], $this->numbers($this->service()->quote($expense, $debtor->id, $debtor->id)));
    }

    public function test_quota_of_a_manually_closed_cycle_is_excluded_as_closed(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario(self::SIX, paid: false);
        $this->closeCycleManually($group, '2026-09-01', '2026-09-30');

        $quote = $this->service()->quote($expense, $debtor->id, $debtor->id);

        $this->assertSame([5], $this->numbers($quote));
        $this->assertSame([['number' => 6, 'reason' => 'closed']], $quote['excluded']);
    }

    public function test_quota_of_a_cycle_with_settlement_proof_is_excluded_as_closed(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario(self::SIX, paid: false);
        SettlementConfirmation::create([
            'group_id' => $group->id,
            'cycle_start' => '2026-09-01',
            'cycle_end' => '2026-09-30',
            'from_user_id' => $debtor->id,
            'to_user_id' => $creditor->id,
            'amount' => 10,
            'proof_path' => 'comprovantes/'.$group->id.'/s.jpg',
            'confirmed_at' => now(),
        ]);

        $quote = $this->service()->quote($expense, $debtor->id, $debtor->id);

        $this->assertSame([5], $this->numbers($quote));
        $this->assertSame('closed', $quote['excluded'][0]['reason']);
    }

    public function test_accepted_or_pending_prepayment_is_excluded_as_already_prepaid(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(self::SIX, paid: false);
        $this->prepay($expense->quotas()->where('number', 5)->first(), $debtor, 'accepted');

        $quote = $this->service()->quote($expense, $debtor->id, $debtor->id);
        $this->assertSame([6], $this->numbers($quote));
        $this->assertSame([['number' => 5, 'reason' => 'already_prepaid']], $quote['excluded']);

        QuotaPrepayment::query()->delete();
        $this->prepay($expense->quotas()->where('number', 5)->first(), $debtor, 'pending');
        $this->assertSame([['number' => 5, 'reason' => 'already_prepaid']], $this->service()->quote($expense, $debtor->id, $debtor->id)['excluded']);
    }

    public function test_refused_or_withdrawn_prepayment_reenters(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(self::SIX, paid: false);
        $this->prepay($expense->quotas()->where('number', 5)->first(), $debtor, 'refused');
        $this->prepay($expense->quotas()->where('number', 6)->first(), $debtor, 'withdrawn');

        $quote = $this->service()->quote($expense, $debtor->id, $debtor->id);

        $this->assertSame([5, 6], $this->numbers($quote));
        $this->assertSame([], $quote['excluded']);
    }

    public function test_everything_already_prepaid_is_refused(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(self::SIX, paid: false);
        $this->prepay($expense->quotas()->where('number', 5)->first(), $debtor, 'accepted');
        $this->prepay($expense->quotas()->where('number', 6)->first(), $debtor, 'pending');

        $this->expectException(PrepaymentRefused::class);
        $this->expectExceptionMessage('Não há parcela em aberto para quitar.');
        $this->service()->payableQuotas($expense, $debtor->id);
    }

    public function test_the_creditor_cannot_pay_off_his_own_share(): void
    {
        [, $creditor, , , $expense] = $this->prepaymentScenario(self::SIX, paid: false);

        $this->expectException(PrepaymentRefused::class);
        $this->service()->quote($expense, $creditor->id, $creditor->id);
    }

    public function test_a_non_participant_is_refused(): void
    {
        [, , , $other, $expense] = $this->prepaymentScenario(self::SIX, paid: false);

        $this->expectException(PrepaymentRefused::class);
        $this->service()->quote($expense, $other->id, $other->id);
    }

    public function test_a_non_installment_expense_is_refused(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10'], paid: false);

        $this->expectException(PrepaymentRefused::class);
        $this->expectExceptionMessage('parcelada');
        $this->service()->quote($expense, $debtor->id, $debtor->id);
    }

    public function test_a_deleted_expense_is_refused(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(self::SIX, paid: false);
        $expense->update(['deleted' => true]);

        $this->expectException(PrepaymentRefused::class);
        $this->service()->quote($expense->fresh(), $debtor->id, $debtor->id);
    }

    public function test_a_future_only_expense_with_no_open_quota_is_refused(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(['2026-05-10', '2026-06-10'], paid: false);

        $this->expectException(PrepaymentRefused::class);
        $this->expectExceptionMessage('Não há parcela em aberto');
        $this->service()->quote($expense, $debtor->id, $debtor->id);
    }

    public function test_someone_who_cannot_send_gets_403_before_any_quota_lookup(): void
    {
        [, , $debtor, $other, $expense] = $this->prepaymentScenario(self::SIX, paid: false);

        try {
            $this->service()->quote($expense, $debtor->id, $other->id);
            $this->fail('esperava 403');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_the_responsible_can_quote_for_the_debtor(): void
    {
        [$group, , $debtor, $other, $expense] = $this->prepaymentScenario(self::SIX, paid: false);
        $this->linkResponsible($group, $debtor, $other);

        $this->assertSame(2, $this->service()->quote($expense, $debtor->id, $other->id)['count']);
    }

    public function test_the_total_is_the_sum_of_rounded_parts_not_total_divided_by_n(): void
    {
        [, , $debtor, $other, $expense] = $this->prepaymentScenario(self::SIX, paid: false);
        $expense->payers()->attach($other->id);

        $quote = $this->service()->quote($expense, $debtor->id, $debtor->id);

        // 100 ÷ 3 = 33,33 por parcela; duas parcelas = 66,66 (e não 66,67 de 200 ÷ 3).
        $this->assertSame(33.33, $quote['quotas'][0]['amount']);
        $this->assertSame(66.66, $quote['total']);
    }

    public function test_the_quote_writes_nothing(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(self::SIX, paid: false);

        $this->service()->quote($expense, $debtor->id, $debtor->id);

        $this->assertSame(0, QuotaPrepayment::count());
    }
}
