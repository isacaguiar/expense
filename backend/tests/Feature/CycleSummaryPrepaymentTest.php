<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\Quota;
use App\Models\QuotaPrepayment;
use App\Models\User;
use App\Services\CycleSummaryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/**
 * TASK-692 (feature 20261129-adiantamento-de-parcela, plan §3): o adiantamento **aceito** desconta a parte
 * do devedor em `balances` e no acerto par a par; `entries` expõe `quotaId` e `expenses[].prepaid` só existe
 * quando há aceito.
 */
class CycleSummaryPrepaymentTest extends TestCase
{
    use BuildsPrepaymentScenarios;
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** O ciclo de agosto/2026 calculado ao vivo. */
    private function compute(Group $group): array
    {
        return app(CycleSummaryService::class)->compute($group->fresh(), Carbon::parse('2026-08-01'), Carbon::parse('2026-08-31'));
    }

    /** Cria o adiantamento do `$debtor` na `$quota`, no estado do `$state` (`accepted`, `refused`, `withdrawn` ou vazio). */
    private function prepay(Group $group, Expense $expense, Quota $quota, User $creditor, User $debtor, float $amount = 50, string $state = 'accepted'): QuotaPrepayment
    {
        $factory = QuotaPrepayment::factory();
        $factory = $state === '' ? $factory : $factory->{$state}();

        return $factory->create([
            'group_id' => $group->id,
            'expense_id' => $expense->id,
            'quota_id' => $quota->id,
            'user_id' => $debtor->id,
            'creditor_id' => $creditor->id,
            'amount' => $amount,
        ]);
    }

    /** @return array<int, float> saldo por usuário */
    private function balances(array $summary): array
    {
        return collect($summary['balances'])->mapWithKeys(fn ($b) => [$b['user_id'] => $b['balance']])->all();
    }

    public function test_without_a_prepayment_the_debtor_owes_his_share(): void
    {
        [$group, $creditor, $debtor] = $this->prepaymentScenario();

        $summary = $this->compute($group);

        $this->assertSame([['from_user_id' => $debtor->id, 'to_user_id' => $creditor->id, 'amount' => 50.0]], $summary['settlements']);
        $this->assertSame([$creditor->id => 50.0, $debtor->id => -50.0], array_intersect_key($this->balances($summary), [$creditor->id => 1, $debtor->id => 1]));
    }

    public function test_an_accepted_prepayment_of_the_whole_share_zeroes_the_pair_and_the_balances(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->prepay($group, $expense, $quota, $creditor, $debtor);

        $summary = $this->compute($group);

        $this->assertSame([], $summary['settlements']);
        $balances = $this->balances($summary);
        $this->assertSame(0.0, $balances[$creditor->id]);
        $this->assertSame(0.0, $balances[$debtor->id]);
    }

    public function test_the_totals_do_not_change(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $before = $this->compute($group)['totals'];

        $this->prepay($group, $expense, $quota, $creditor, $debtor);

        $this->assertSame($before, $this->compute($group)['totals']);
        $this->assertSame(['total' => 100.0, 'paid' => 100.0, 'pending' => 0.0], $before);
    }

    public function test_a_partial_amount_leaves_the_rest_in_the_settlement(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->prepay($group, $expense, $quota, $creditor, $debtor, 20);

        $summary = $this->compute($group);

        $this->assertSame([['from_user_id' => $debtor->id, 'to_user_id' => $creditor->id, 'amount' => 30.0]], $summary['settlements']);
        $this->assertSame(-30.0, $this->balances($summary)[$debtor->id]);
    }

    public function test_a_net_that_flips_changes_the_direction_of_the_settlement(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        // O devedor pagou R$ 30 numa despesa dividida com o credor: o credor lhe deve R$ 15.
        $reverse = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-08-12', 'description' => 'Volta', 'expense_type' => 'IN_CASH',
            'installments' => 1, 'total_value' => 30, 'group_id' => $group->id, 'user_creator_id' => $debtor->id,
            'user_payer_id' => $debtor->id, 'deleted' => false,
        ]);
        $reverse->payers()->sync([$creditor->id, $debtor->id]);
        $reverse->quotas()->create(['date_expected' => '2026-08-12', 'number' => 1, 'paid' => true, 'value_quota' => 30]);
        $this->assertSame(35.0, $this->compute($group)['settlements'][0]['amount']);

        $this->prepay($group, $expense, $quota, $creditor, $debtor);

        $this->assertSame(
            [['from_user_id' => $creditor->id, 'to_user_id' => $debtor->id, 'amount' => 15.0]],
            $this->compute($group)['settlements']
        );
    }

    public function test_the_rounding_residue_falls_into_the_net_and_the_others_keep_their_share(): void
    {
        [$group, $creditor, $debtor, $other, $expense, $quota] = $this->prepaymentScenario();
        $expense->payers()->attach($other->id);
        // 100 ÷ 3 = 33,3333…; o devedor adiantou 33,33 (arredondado) e o terceiro nada.
        $this->prepay($group, $expense, $quota, $creditor, $debtor, 33.33);

        $summary = $this->compute($group);

        $this->assertSame(
            [['from_user_id' => $other->id, 'to_user_id' => $creditor->id, 'amount' => 33.33]],
            $summary['settlements'],
            'o resíduo de R$ 0,0033 some no arredondamento e o divisor do terceiro não muda'
        );
        $this->assertSame(0.0, $this->balances($summary)[$debtor->id]);
    }

    public function test_only_accepted_counts_and_the_other_states_leave_the_summary_untouched(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $baseline = $this->compute($group);

        foreach (['', 'refused', 'withdrawn'] as $state) {
            QuotaPrepayment::query()->delete();
            $this->prepay($group, $expense, $quota, $creditor, $debtor, 50, $state);

            $this->assertSame($baseline, $this->compute($group), "estado '{$state}' não pode alterar o resumo");
        }
    }

    public function test_the_prepaid_field_exists_only_with_an_accepted_prepayment(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->assertArrayNotHasKey('prepaid', $this->compute($group)['expenses'][0]);

        $this->prepay($group, $expense, $quota, $creditor, $debtor, 50, 'refused');
        $this->assertArrayNotHasKey('prepaid', $this->compute($group)['expenses'][0]);

        QuotaPrepayment::query()->delete();
        $this->prepay($group, $expense, $quota, $creditor, $debtor, 42.5);

        $this->assertSame([['userId' => $debtor->id, 'amount' => 42.5]], $this->compute($group)['expenses'][0]['prepaid']);
    }

    public function test_an_accepted_prepayment_of_another_cycle_does_not_touch_this_one(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);
        $future = $expense->quotas()->where('number', 2)->first();
        $this->prepay($group, $expense, $future, $creditor, $debtor);

        $summary = $this->compute($group);

        $this->assertSame([['from_user_id' => $debtor->id, 'to_user_id' => $creditor->id, 'amount' => 50.0]], $summary['settlements']);
        $this->assertArrayNotHasKey('prepaid', $summary['expenses'][0]);
        $this->assertNotNull($quota);
    }

    public function test_the_accepted_prepayments_are_read_in_a_single_query(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario(['2026-08-10']);
        $this->prepay($group, $expense, $quota, $creditor, $debtor);
        $group = $group->fresh();
        $group->members;

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });
        app(CycleSummaryService::class)->compute($group, Carbon::parse('2026-08-01'), Carbon::parse('2026-08-31'));

        $this->assertCount(1, array_filter($queries, fn ($sql) => str_contains($sql, '`ex_quota_prepayments`')));
    }

    public function test_entries_expose_the_quota_id_and_a_projected_fixed_occurrence_has_none(): void
    {
        [$group, $creditor, $debtor, , $cash, $cashQuota] = $this->prepaymentScenario();
        $installments = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-08-05', 'description' => 'Parcelada', 'expense_type' => 'IN_INSTALLMENTS',
            'installments' => 2, 'total_value' => 200, 'group_id' => $group->id, 'user_creator_id' => $creditor->id,
            'user_payer_id' => $creditor->id, 'deleted' => false,
        ]);
        $installments->payers()->sync([$creditor->id, $debtor->id]);
        $installmentQuota = $installments->quotas()->create(['date_expected' => '2026-08-05', 'number' => 1, 'paid' => false, 'value_quota' => 100]);
        $fixed = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-06-15', 'description' => 'Fixa', 'expense_type' => 'FIXED',
            'installments' => 1, 'total_value' => 60, 'group_id' => $group->id, 'user_creator_id' => $creditor->id,
            'user_payer_id' => $creditor->id, 'deleted' => false,
        ]);
        $fixed->payers()->sync([$creditor->id, $debtor->id]);

        $byExpense = app(CycleSummaryService::class)
            ->entries($group->id, Carbon::parse('2026-08-01'), Carbon::parse('2026-08-31'))
            ->mapWithKeys(fn (array $entry) => [$entry['expense']->id => $entry['quotaId']]);

        $this->assertSame($cashQuota->id, $byExpense[$cash->id]);
        $this->assertSame($installmentQuota->id, $byExpense[$installments->id]);
        $this->assertNull($byExpense[$fixed->id]);
    }

    public function test_a_materialized_fixed_occurrence_exposes_its_quota_id(): void
    {
        [$group, $creditor, $debtor] = $this->prepaymentScenario();
        $fixed = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-06-15', 'description' => 'Fixa', 'expense_type' => 'FIXED',
            'installments' => 1, 'total_value' => 60, 'group_id' => $group->id, 'user_creator_id' => $creditor->id,
            'user_payer_id' => $creditor->id, 'deleted' => false,
        ]);
        $fixed->payers()->sync([$creditor->id, $debtor->id]);
        $quota = $fixed->quotas()->create(['date_expected' => '2026-08-15', 'number' => 1, 'paid' => true, 'value_quota' => 60]);

        $entry = app(CycleSummaryService::class)
            ->entries($group->id, Carbon::parse('2026-08-01'), Carbon::parse('2026-08-31'))
            ->first(fn (array $e) => $e['expense']->id === $fixed->id);

        $this->assertSame($quota->id, $entry['quotaId']);

        $this->prepay($group, $fixed, $quota, $creditor, $debtor, 30);
        $settlement = collect($this->compute($group)['settlements'])->first();
        $this->assertSame(50.0, $settlement['amount'], 'só a Fixa foi adiantada: sobram os R$ 50 da outra despesa');
    }
}
