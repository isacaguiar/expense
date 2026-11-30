<?php

namespace Tests\Feature;

use App\Models\Quota;
use App\Models\QuotaPrepayment;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/**
 * TASK-695 (feature 20261129-adiantamento-de-parcela, plan §4): a edição da despesa e a interrupção da
 * recorrência Fixa não passam por cima de um adiantamento aceito ou pendente de ciclo decidível.
 */
class PrepaymentLocksEditTest extends TestCase
{
    use BuildsPrepaymentScenarios;
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function prepay($group, $creditor, $debtor, $expense, Quota $quota, string $state = 'accepted'): QuotaPrepayment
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

    private function edit($user, $expense, array $payload)
    {
        return $this->withToken(auth('api')->login($user))->putJson("/api/expenses/{$expense->id}", $payload);
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function lockedPayloads(): array
    {
        return [
            'total_value' => [['total_value' => 80]],
            'date_payment' => [['date_payment' => '2026-08-12']],
            'user_payer_id' => [['user_payer_id' => 'debtor']],
            'payers' => [['payers' => ['creditor']]],
            'expense_type' => [['expense_type' => 'IN_CASH']],
            'installments' => [['installments' => 3]],
            'quotas' => [['quotas' => [['number' => 1, 'date_expected' => '2026-08-10', 'value_quota' => 100]]]],
        ];
    }

    /** @dataProvider lockedPayloads */
    public function test_a_blocking_prepayment_locks_each_sensitive_field(array $payload): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->prepay($group, $creditor, $debtor, $expense, $quota);
        $payload = json_decode(str_replace(['"debtor"', '"creditor"'], [(string) $debtor->id, (string) $creditor->id], json_encode($payload)), true);

        $this->edit($creditor, $expense, $payload)->assertStatus(422)
            ->assertJsonPath('error', 'Esta despesa tem adiantamento e não pode ser alterada.');
    }

    public function test_the_description_stays_free(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->prepay($group, $creditor, $debtor, $expense, $quota);

        $this->edit($creditor, $expense, ['description' => 'Novo nome'])->assertOk();
        $this->assertSame('Novo nome', $expense->fresh()->description);
    }

    public function test_a_pending_prepayment_of_an_open_cycle_also_locks(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->prepay($group, $creditor, $debtor, $expense, $quota, 'pending');

        $this->edit($creditor, $expense, ['date_payment' => '2026-08-12'])->assertStatus(422)
            ->assertJsonPath('error', 'Esta despesa tem adiantamento e não pode ser alterada.');
    }

    public function test_a_refused_or_withdrawn_prepayment_does_not_lock(): void
    {
        foreach (['refused', 'withdrawn'] as $state) {
            [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
            $this->prepay($group, $creditor, $debtor, $expense, $quota, $state);

            $response = $this->edit($creditor, $expense, ['date_payment' => '2026-08-12']);

            $this->assertNotSame('Esta despesa tem adiantamento e não pode ser alterada.', $response->json('error'), $state);
        }
    }

    public function test_without_a_prepayment_the_edit_is_not_blocked_by_the_new_lock(): void
    {
        [, $creditor, , , $expense] = $this->prepaymentScenario();

        $response = $this->edit($creditor, $expense, ['date_payment' => '2026-08-12']);

        $this->assertNotSame('Esta despesa tem adiantamento e não pode ser alterada.', $response->json('error'));
    }

    private function fixedScenario(): array
    {
        [$group, $creditor, $debtor, $other, $expense, $quota] = $this->prepaymentScenario();
        $expense->update(['expense_type' => 'FIXED', 'date_payment' => '2026-06-10']);
        $quota->update(['date_expected' => '2026-08-10']);

        return [$group, $creditor, $debtor, $other, $expense, $quota];
    }

    private function stop($user, $expense, int $year, int $month)
    {
        return $this->withToken(auth('api')->login($user))
            ->postJson("/api/expenses/{$expense->id}/stop-recurrence", ['year' => $year, 'month' => $month]);
    }

    public function test_stop_recurrence_is_refused_when_the_cut_drops_an_occurrence_with_a_prepayment(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->fixedScenario();
        $this->prepay($group, $creditor, $debtor, $expense, $quota);

        $this->stop($creditor, $expense, 2026, 8)->assertStatus(422);
        $this->assertNull($expense->fresh()->fixed_recurrence_ends_at);
    }

    public function test_stop_recurrence_is_refused_when_the_prepayment_is_in_a_later_month(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->fixedScenario();
        $this->prepay($group, $creditor, $debtor, $expense, $quota);

        $this->stop($creditor, $expense, 2026, 8)->assertStatus(422);
        $this->stop($creditor, $expense, 2026, 9)->assertOk();
        $this->assertNotNull($expense->fresh()->fixed_recurrence_ends_at);
    }

    public function test_the_cut_includes_an_occurrence_on_the_first_day_of_the_cut_month(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->fixedScenario();
        $quota->update(['date_expected' => '2026-08-01']);
        $this->prepay($group, $creditor, $debtor, $expense, $quota->fresh());

        $this->stop($creditor, $expense, 2026, 8)->assertStatus(422);
    }

    public function test_stop_recurrence_passes_with_a_refused_prepayment_or_none(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->fixedScenario();
        $this->prepay($group, $creditor, $debtor, $expense, $quota, 'refused');

        $this->stop($creditor, $expense, 2026, 8)->assertOk();
    }
}
