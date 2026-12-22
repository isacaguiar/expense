<?php

namespace Tests\Feature;

use App\Models\QuotaPrepayment;
use App\Models\User;
use App\Services\QuotaPayoffService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/** TASK-973 (plan §4): `prepayments[].batchId` e `canPayoff` nas respostas de ciclo. "Agora" é 19/08/2026. */
class PayoffResponseDecoratorTest extends TestCase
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

    private function summary(User $viewer, $group): TestResponse
    {
        return $this->withToken(auth('api')->login($viewer))->getJson("/api/groups/{$group->id}/expenses/summary?cycles_ago=0")->assertOk();
    }

    private function entry(TestResponse $response, $expense): array
    {
        return collect($response->json('expenses'))->firstWhere('id', $expense->id);
    }

    private function payoff($expense, User $debtor, ?User $sender = null): array
    {
        $path = "comprovantes/{$expense->group_id}/".uniqid().'.jpg';
        Storage::disk('local')->put($path, 'x');

        return app(QuotaPayoffService::class)->submit($expense, $debtor->id, ($sender ?? $debtor)->id, $path, null);
    }

    public function test_can_payoff_goes_to_the_debtor_and_never_to_the_creditor(): void
    {
        [$group, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario(self::FOUR, paid: false);

        $this->assertTrue($this->entry($this->summary($debtor, $group), $expense)['canPayoff']);
        $this->assertArrayNotHasKey('canPayoff', $this->entry($this->summary($creditor, $group), $expense));
        $this->assertArrayNotHasKey('canPayoff', $this->entry($this->summary($other, $group), $expense), 'terceiro não participante');
    }

    public function test_the_responsible_gets_can_payoff(): void
    {
        [$group, , $debtor, $other, $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->linkResponsible($group, $debtor, $other);

        $this->assertTrue($this->entry($this->summary($other, $group), $expense)['canPayoff']);
    }

    public function test_a_single_installment_or_cash_expense_never_gets_can_payoff(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10'], paid: false);

        $this->assertArrayNotHasKey('canPayoff', $this->entry($this->summary($debtor, $group), $expense));
    }

    public function test_a_pending_or_accepted_batch_hides_it_but_refused_and_withdrawn_do_not(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->payoff($expense, $debtor);
        $this->assertArrayNotHasKey('canPayoff', $this->entry($this->summary($debtor, $group), $expense), 'pendente');

        app(QuotaPayoffService::class)->accept($expense, $debtor->id, $creditor->id);
        $this->assertArrayNotHasKey('canPayoff', $this->entry($this->summary($debtor, $group), $expense), 'aceito');

        QuotaPrepayment::query()->update(['accepted_at' => null, 'refused_at' => now()]);
        $this->assertTrue($this->entry($this->summary($debtor, $group), $expense)['canPayoff'], 'recusado');

        QuotaPrepayment::query()->update(['refused_at' => null, 'withdrawn_at' => now()]);
        $this->assertTrue($this->entry($this->summary($debtor, $group), $expense)['canPayoff'], 'retirado');
    }

    public function test_a_batch_in_another_cycle_still_hides_it(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->payoff($expense, $debtor);

        $future = $this->withToken(auth('api')->login($debtor))->getJson("/api/groups/{$group->id}/expenses/summary?cycles_ago=-1")->assertOk();

        $this->assertArrayNotHasKey('canPayoff', $this->entry($future, $expense));
    }

    public function test_batch_id_is_present_only_on_batch_rows(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $result = $this->payoff($expense, $debtor);

        $item = $this->entry($this->summary($creditor, $group), $expense)['prepayments'][0];
        $this->assertSame($result['batchId'], $item['batchId']);

        QuotaPrepayment::query()->update(['batch_id' => null]);
        $this->assertArrayNotHasKey('batchId', $this->entry($this->summary($creditor, $group), $expense)['prepayments'][0]);
    }

    public function test_close_and_reopen_carry_both_keys(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $result = $this->payoff($expense, $debtor);
        $token = auth('api')->login($creditor);

        $closed = $this->withToken($token)->postJson("/api/groups/{$group->id}/expenses/close")->assertOk();
        $this->assertSame($result['batchId'], $this->entry($closed, $expense)['prepayments'][0]['batchId']);

        $reopened = $this->withToken($token)->postJson("/api/groups/{$group->id}/expenses/reopen")->assertOk();
        $this->assertSame($result['batchId'], $this->entry($reopened, $expense)['prepayments'][0]['batchId']);
        $this->assertArrayNotHasKey('canPayoff', $this->entry($reopened, $expense), 'o credor nunca recebe');
    }

    public function test_the_keys_are_absent_from_a_summary_without_payoff_and_with_no_batch(): void
    {
        [$group, $creditor, , , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);

        $entry = $this->entry($this->summary($creditor, $group), $expense);

        $this->assertArrayNotHasKey('prepayments', $entry);
        $this->assertArrayNotHasKey('canPayoff', $entry);
    }
}
