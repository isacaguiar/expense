<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\GroupCycleSnapshot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Feature 20261222-update-despesa-confere-ciclo-fechado (BL-077): o `update()` confere a competência da
 * data FINAL da edição, com a mesma regra do `store()`. Relógio fixo em 2026-08-15, grupo sem
 * `closing_day` (ciclo = mês civil): julho/2026 está fechado por data; agosto está aberto; setembro é futuro.
 */
class ExpenseUpdateClosedCompetenceTest extends TestCase
{
    use DatabaseTransactions;

    private const CLOSED = 'Não é possível alterar dados de uma competência já fechada.';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-08-15 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  list<string>  $quotaDates
     * @return array{0: User, 1: Group, 2: Expense}
     */
    private function scenario(array $overrides = [], array $quotaDates = ['2026-08-15']): array
    {
        $creator = User::factory()->create();
        $group = Group::create(['name' => 'Grupo de teste', 'created_by' => $creator->id]);
        $group->members()->attach($creator->id);

        $count = count($quotaDates);
        $expense = Expense::create(array_merge([
            'create_date' => now(),
            'date_payment' => '2026-08-15',
            'description' => 'Despesa de teste',
            'expense_type' => $count > 1 ? 'IN_INSTALLMENTS' : 'IN_CASH',
            'installments' => $count,
            'total_value' => 100 * $count,
            'group_id' => $group->id,
            'user_creator_id' => $creator->id,
            'user_payer_id' => $creator->id,
            'deleted' => false,
        ], $overrides));
        $expense->payers()->attach($creator->id);

        foreach ($quotaDates as $index => $date) {
            $expense->quotas()->create(['date_expected' => $date, 'number' => $index + 1, 'paid' => false, 'value_quota' => 100]);
        }

        return [$creator, $group, $expense];
    }

    private function updateExpense(User $user, Expense $expense, array $payload)
    {
        return $this->withToken(auth('api')->login($user))->putJson("/api/expenses/{$expense->id}", $payload);
    }

    /** O que um `update()` recusado não pode ter mexido. */
    private function assertUntouched(Expense $expense, string $date, array $quotaDates): void
    {
        $this->assertSame($date, $expense->fresh()->date_payment->toDateString());
        $this->assertSame(
            $quotaDates,
            $expense->quotas()->orderBy('number')->get()->map(fn ($q) => $q->date_expected->toDateString())->all()
        );
    }

    public function test_in_cash_moved_to_a_month_closed_by_date_is_refused_and_nothing_is_written(): void
    {
        [$user, , $expense] = $this->scenario();

        $this->updateExpense($user, $expense, ['date_payment' => '2026-07-10'])
            ->assertStatus(422)
            ->assertJsonPath('error', self::CLOSED);

        $this->assertUntouched($expense, '2026-08-15', ['2026-08-15']);
    }

    public function test_in_cash_moved_to_a_manually_closed_cycle_is_refused(): void
    {
        [$user, $group, $expense] = $this->scenario();
        GroupCycleSnapshot::create([
            'group_id' => $group->id,
            'cycle_start' => '2026-09-01',
            'cycle_end' => '2026-09-30',
            'totals' => ['total' => 0, 'paid' => 0, 'pending' => 0],
            'expenses' => [],
            'balances' => [],
            'closed_manually_at' => now(),
        ]);

        $this->updateExpense($user, $expense, ['date_payment' => '2026-09-10'])
            ->assertStatus(422)
            ->assertJsonPath('error', self::CLOSED);

        $this->assertUntouched($expense, '2026-08-15', ['2026-08-15']);
    }

    public function test_in_cash_moved_to_an_open_month_is_accepted_and_the_quota_follows(): void
    {
        [$user, , $expense] = $this->scenario();

        $this->updateExpense($user, $expense, ['date_payment' => '2026-08-20'])->assertOk();

        $this->assertUntouched($expense, '2026-08-20', ['2026-08-20']);
    }

    public function test_resending_the_stored_date_is_not_a_move(): void
    {
        [$user, , $expense] = $this->scenario();

        $this->updateExpense($user, $expense, ['date_payment' => '2026-08-15', 'description' => 'Nova descrição'])->assertOk();

        $this->assertSame('Nova descrição', $expense->fresh()->description);
        $this->assertUntouched($expense, '2026-08-15', ['2026-08-15']);
    }

    public function test_description_only_edit_is_not_checked(): void
    {
        [$user, , $expense] = $this->scenario();

        $this->updateExpense($user, $expense, ['description' => 'Só a descrição'])->assertOk();
    }

    public function test_in_cash_with_a_paid_quota_cannot_move_only_the_date_to_a_closed_month(): void
    {
        [$user, , $expense] = $this->scenario();
        $expense->quotas()->update(['paid' => true]);

        $this->updateExpense($user, $expense, ['date_payment' => '2026-07-10'])
            ->assertStatus(422)
            ->assertJsonPath('error', self::CLOSED);

        $this->assertSame('2026-08-15', $expense->fresh()->date_payment->toDateString());
    }

    public function test_fixed_moved_to_a_closed_month_is_refused(): void
    {
        [$user, , $expense] = $this->scenario(['expense_type' => 'FIXED']);

        $this->updateExpense($user, $expense, ['date_payment' => '2026-07-10'])
            ->assertStatus(422)
            ->assertJsonPath('error', self::CLOSED);

        $this->assertSame('2026-08-15', $expense->fresh()->date_payment->toDateString());
    }

    public function test_fixed_moved_to_an_open_month_is_accepted(): void
    {
        [$user, , $expense] = $this->scenario(['expense_type' => 'FIXED']);

        $this->updateExpense($user, $expense, ['date_payment' => '2026-08-25'])->assertOk();

        $this->assertSame('2026-08-25', $expense->fresh()->date_payment->toDateString());
    }

    public function test_fixed_with_its_date_in_a_closed_month_can_still_move_the_day_inside_that_month(): void
    {
        [$user, , $expense] = $this->scenario(['expense_type' => 'FIXED', 'date_payment' => '2026-06-05']);

        $this->updateExpense($user, $expense, ['date_payment' => '2026-06-10'])->assertOk();

        $this->assertSame('2026-06-10', $expense->fresh()->date_payment->toDateString());
    }

    public function test_fixed_with_its_date_in_a_closed_month_cannot_move_to_another_closed_month(): void
    {
        [$user, , $expense] = $this->scenario(['expense_type' => 'FIXED', 'date_payment' => '2026-06-05']);

        $this->updateExpense($user, $expense, ['date_payment' => '2026-05-20'])
            ->assertStatus(422)
            ->assertJsonPath('error', self::CLOSED);

        $this->assertSame('2026-06-05', $expense->fresh()->date_payment->toDateString());
    }

    private const ALL_CLOSED = 'Esta despesa parcelada está inteira em competências já fechadas. Para registrá-la, ao menos a última parcela precisa cair num ciclo ainda aberto.';

    public function test_installments_moved_so_that_every_quota_is_in_a_closed_month_is_refused_and_nothing_is_written(): void
    {
        [$user, , $expense] = $this->scenario([], ['2026-08-15', '2026-09-15']);

        // Duas parcelas a partir de 10/05: maio e junho, ambos fechados.
        $this->updateExpense($user, $expense, ['date_payment' => '2026-05-10'])
            ->assertStatus(422)
            ->assertJsonPath('error', self::ALL_CLOSED);

        $this->assertUntouched($expense, '2026-08-15', ['2026-08-15', '2026-09-15']);
    }

    public function test_retroactive_installments_with_one_quota_in_an_open_month_are_accepted(): void
    {
        [$user, , $expense] = $this->scenario([], ['2026-08-15', '2026-09-15']);

        // A partir de 10/07: julho (fechado) e agosto (aberto).
        $this->updateExpense($user, $expense, ['date_payment' => '2026-07-10'])->assertOk();

        $this->assertUntouched($expense, '2026-07-10', ['2026-07-10', '2026-08-10']);
    }

    public function test_type_change_to_installments_with_client_quotas_all_in_closed_months_is_refused(): void
    {
        [$user, , $expense] = $this->scenario();

        $this->updateExpense($user, $expense, [
            'expense_type' => 'IN_INSTALLMENTS',
            'installments' => 2,
            'quotas' => [
                ['number' => 1, 'date_expected' => '2026-06-10', 'value_quota' => 50],
                ['number' => 2, 'date_expected' => '2026-07-10', 'value_quota' => 50],
            ],
        ])
            ->assertStatus(422)
            ->assertJsonPath('error', self::ALL_CLOSED);

        $this->assertUntouched($expense, '2026-08-15', ['2026-08-15']);
        $this->assertSame('IN_CASH', $expense->fresh()->expense_type);
    }

    public function test_type_change_to_installments_with_one_client_quota_in_an_open_month_is_accepted(): void
    {
        [$user, , $expense] = $this->scenario();

        $this->updateExpense($user, $expense, [
            'expense_type' => 'IN_INSTALLMENTS',
            'installments' => 2,
            'quotas' => [
                ['number' => 1, 'date_expected' => '2026-07-10', 'value_quota' => 50],
                ['number' => 2, 'date_expected' => '2026-08-20', 'value_quota' => 50],
            ],
        ])->assertOk();

        $this->assertUntouched($expense, '2026-08-15', ['2026-07-10', '2026-08-20']);
        $this->assertSame('IN_INSTALLMENTS', $expense->fresh()->expense_type);
    }

    public function test_installments_edit_that_keeps_date_value_and_count_is_not_checked(): void
    {
        [$user, , $expense] = $this->scenario([], ['2026-08-15', '2026-09-15']);

        $this->updateExpense($user, $expense, ['description' => 'Só a descrição', 'date_payment' => '2026-08-15'])->assertOk();

        $this->assertUntouched($expense, '2026-08-15', ['2026-08-15', '2026-09-15']);
    }
}
