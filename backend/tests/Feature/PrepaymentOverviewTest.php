<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Quota;
use App\Models\QuotaPrepayment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/**
 * TASK-700 (feature 20261129-adiantamento-de-parcela, plan §8): `GET /api/me/overview` traz `my_share_prepaid` e
 * `prepayment` nos `my_items`, com `my_share` líquida do aceito, e `owe`/`receive` reconciliam com `settlements`.
 */
class PrepaymentOverviewTest extends TestCase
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
            'user_id' => $debtor->id, 'creditor_id' => $creditor->id, 'cycle_start' => '2026-08-01',
        ]);
    }

    /** Uma segunda despesa do credor, paga e dividida com o devedor, que fica devendo R$ 20,00 dela. */
    private function secondExpense($group, $creditor, $debtor): Expense
    {
        $expense = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-08-12', 'description' => 'Mercado', 'expense_type' => 'IN_CASH',
            'installments' => 1, 'total_value' => 40, 'group_id' => $group->id, 'user_creator_id' => $creditor->id,
            'user_payer_id' => $creditor->id, 'deleted' => false,
        ]);
        $expense->payers()->sync([$creditor->id, $debtor->id]);
        $expense->quotas()->create(['date_expected' => '2026-08-12', 'number' => 1, 'paid' => true, 'value_quota' => 40]);

        return $expense;
    }

    private function overview(User $user, $group): array
    {
        $response = $this->withToken(auth('api')->login($user))->getJson('/api/me/overview')->assertOk();

        return collect($response->json('groups'))->firstWhere('group.id', $group->id);
    }

    private function item(array $overview, $expense): ?array
    {
        return collect($overview['my_items'])->firstWhere('expense_id', $expense->id);
    }

    private function settlements(User $user, $group): TestResponse
    {
        return $this->withToken(auth('api')->login($user))->getJson("/api/groups/{$group->id}/expenses/summary?cycles_ago=0")->assertOk();
    }

    public function test_an_accepted_prepayment_reconciles_owe_and_receive_with_the_settlements(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $group->members()->detach();
        $group->members()->attach([$creditor->id, $debtor->id]);
        $second = $this->secondExpense($group, $creditor, $debtor);
        $this->prepay($group, $creditor, $debtor, $expense, $quota, 'accepted');

        $settlements = $this->settlements($debtor, $group)->json('settlements');
        $this->assertCount(1, $settlements);
        $this->assertEquals(20, $settlements[0]['amount'], 'o acerto já desconta os R$ 50,00 aceitos');

        $mine = $this->overview($debtor, $group);
        $this->assertEquals(20, $mine['owe']['total']);
        $this->assertEquals($settlements[0]['amount'], $mine['owe']['total']);
        $this->assertEquals($settlements[0]['amount'], $mine['to_pay'][0]['amount']);

        $theirs = $this->overview($creditor, $group);
        $this->assertEquals(20, $theirs['receive']['total']);

        $this->assertEquals(20.0, array_sum(array_column($mine['my_items'], 'my_share')), 'a soma dos itens reconcilia com o que ele deve');
        $this->assertEquals(0, $this->item($mine, $expense)['my_share']);
        $this->assertEquals(50, $this->item($mine, $expense)['my_share_prepaid']);
        $this->assertEquals(20, $this->item($mine, $second)['my_share']);
        $this->assertEquals(0, $this->item($mine, $second)['my_share_prepaid']);
    }

    public function test_the_prepayment_of_the_user_is_reported_in_every_status(): void
    {
        foreach (['pending' => 'pending', 'accepted' => 'accepted', 'refused' => 'refused', 'withdrawn' => 'withdrawn'] as $state => $expected) {
            [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
            $this->prepay($group, $creditor, $debtor, $expense, $quota, $state);

            $item = $this->item($this->overview($debtor, $group), $expense);

            $this->assertSame($expected, $item['prepayment']['status'], $state);
            $this->assertEquals(50, $item['prepayment']['amount']);
            $this->assertSame(['status', 'amount'], array_keys($item['prepayment']));
        }
    }

    public function test_only_the_accepted_amount_comes_off_my_share(): void
    {
        foreach (['pending', 'refused', 'withdrawn'] as $state) {
            [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
            $this->prepay($group, $creditor, $debtor, $expense, $quota, $state);

            $item = $this->item($this->overview($debtor, $group), $expense);

            $this->assertEquals(50, $item['my_share'], $state);
            $this->assertEquals(0, $item['my_share_prepaid'], $state);
        }
    }

    public function test_a_prepayment_of_another_cycle_does_not_show_in_this_one(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);
        $future = $expense->quotas()->where('number', 2)->first();
        $this->prepay($group, $creditor, $debtor, $expense, $future, 'accepted')->forceFill(['cycle_start' => '2026-09-01'])->save();

        $item = $this->item($this->overview($debtor, $group), $expense);

        $this->assertNull($item['prepayment'], 'agosto não mostra o adiantamento da parcela de setembro');
        $this->assertEquals(0, $item['my_share_prepaid']);
    }

    public function test_a_pending_prepayment_of_a_cycle_that_stopped_deciding_is_expired(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->prepay($group, $creditor, $debtor, $expense, $quota);
        $this->closeCycleManually($group, '2026-08-01', '2026-08-31');

        $this->assertSame('expired', $this->item($this->overview($debtor, $group), $expense)['prepayment']['status']);
    }

    public function test_without_a_prepayment_the_item_keeps_its_values_and_gets_neutral_keys(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();

        $item = $this->item($this->overview($debtor, $group), $expense);

        $this->assertEquals(50, $item['my_share']);
        $this->assertEquals(0, $item['my_share_prepaid']);
        $this->assertNull($item['prepayment']);
        $this->assertTrue($item['paid'], 'paid não muda');
    }

    public function test_the_creditor_and_other_members_never_see_someone_elses_prepayment(): void
    {
        [$group, $creditor, $debtor, $other, $expense, $quota] = $this->prepaymentScenario();
        $this->prepay($group, $creditor, $debtor, $expense, $quota, 'accepted');

        $creditorItem = $this->item($this->overview($creditor, $group), $expense);
        $this->assertNull($creditorItem['prepayment']);
        $this->assertEquals(0, $creditorItem['my_share_prepaid']);
        $this->assertEquals(50, $creditorItem['my_share'], 'a parte do credor na própria despesa não muda');

        $this->assertNull($this->item($this->overview($other, $group), $expense), 'quem não participa nem vê o item');
    }

    public function test_the_existing_fields_of_the_overview_are_all_still_there(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario();

        $overview = $this->overview($debtor, $group);
        $item = $this->item($overview, $expense);

        foreach (['group', 'cycle', 'owe', 'receive', 'to_pay', 'to_receive', 'my_items', 'pending_items_count', 'has_open'] as $key) {
            $this->assertArrayHasKey($key, $overview, $key);
        }
        foreach (['expense_id', 'description', 'date', 'value', 'my_share', 'paid', 'role', 'creditor', 'installment', 'can_pay', 'can_unpay'] as $key) {
            $this->assertArrayHasKey($key, $item, $key);
        }
    }
}
