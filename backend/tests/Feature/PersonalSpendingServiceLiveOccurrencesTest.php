<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\Quota;
use App\Models\QuotaPrepayment;
use App\Models\User;
use App\Services\PersonalSpendingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * As ocorrências vivas do mês civil e a cota do usuário (feature 20261206-controle-de-gastos-pessoais,
 * plan §2.1 passos 1 a 3, TASK-709). Cobre CA-02 e CA-03 no nível do serviço e o acesso (CA-08): grupo vivo
 * em que o usuário é membro hoje, e só as despesas em que ele participa do rateio.
 */
class PersonalSpendingServiceLiveOccurrencesTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

    private User $carla;

    private Group $group;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = User::factory()->create(['name' => 'Ana']);
        $this->bruno = User::factory()->create(['name' => 'Bruno']);
        $this->carla = User::factory()->create(['name' => 'Carla']);
        $this->group = $this->groupOf('Casa', [$this->ana, $this->bruno, $this->carla]);
    }

    /**
     * @param  array<int, User>  $members
     */
    private function groupOf(string $name, array $members): Group
    {
        $group = Group::create(['name' => $name, 'created_by' => $members[0]->id]);
        $group->members()->attach(array_map(fn (User $user) => $user->id, $members));

        return $group;
    }

    /**
     * @param  array<int, User>  $participants
     */
    private function expense(Group $group, User $payer, array $participants, float $total, string $date, string $type = 'IN_CASH', int $installments = 1, array $extra = []): Expense
    {
        $expense = Expense::create(array_merge([
            'create_date' => now(),
            'date_payment' => $date,
            'description' => 'Despesa '.$type,
            'expense_type' => $type,
            'installments' => $installments,
            'total_value' => $total,
            'group_id' => $group->id,
            'user_creator_id' => $payer->id,
            'user_payer_id' => $payer->id,
            'deleted' => false,
        ], $extra));
        $expense->payers()->sync(array_map(fn (User $user) => $user->id, $participants));

        return $expense;
    }

    private function quota(Expense $expense, string $date, float $value, int $number = 1, array $extra = []): Quota
    {
        return $expense->quotas()->create(array_merge([
            'date_expected' => $date,
            'number' => $number,
            'paid' => false,
            'value_quota' => $value,
        ], $extra));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function dezembro(User $user): array
    {
        return app(PersonalSpendingService::class)
            ->liveOccurrences($user, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'))
            ->all();
    }

    public function test_a_cash_expense_split_in_three_gives_each_participant_a_third_in_the_month_of_its_date(): void
    {
        $this->expense($this->group, $this->ana, [$this->ana, $this->bruno, $this->carla], 300, '2026-12-10');

        foreach ([$this->ana, $this->bruno, $this->carla] as $user) {
            $items = $this->dezembro($user);

            $this->assertCount(1, $items);
            $this->assertSame(10000, $items[0]['share_cents']);
            $this->assertSame('2026-12-10', $items[0]['date']);
            $this->assertSame('Casa', $items[0]['group_name']);
            $this->assertSame(3, $items[0]['participants']);
        }
    }

    public function test_the_month_is_the_civil_month_of_the_date_with_both_edges_included(): void
    {
        $this->expense($this->group, $this->ana, [$this->ana, $this->bruno], 100, '2026-11-30');
        $this->expense($this->group, $this->ana, [$this->ana, $this->bruno], 100, '2026-12-01');
        $this->expense($this->group, $this->ana, [$this->ana, $this->bruno], 100, '2026-12-31');
        $this->expense($this->group, $this->ana, [$this->ana, $this->bruno], 100, '2027-01-01');

        $dates = array_column($this->dezembro($this->bruno), 'date');
        sort($dates);

        $this->assertSame(['2026-12-01', '2026-12-31'], $dates);
    }

    public function test_the_share_is_rounded_to_two_decimals_like_the_cycle(): void
    {
        $this->expense($this->group, $this->ana, [$this->ana, $this->bruno, $this->carla], 100, '2026-12-10');

        $this->assertSame(3333, $this->dezembro($this->bruno)[0]['share_cents']);
    }

    public function test_a_payer_who_is_in_the_split_counts_his_own_share_and_one_who_only_paid_for_others_has_none(): void
    {
        // Ana adiantou e participa: a cota dela é a terça parte, não o total.
        $this->expense($this->group, $this->ana, [$this->ana, $this->bruno, $this->carla], 300, '2026-12-10');
        // Ana apenas pagou por Bruno e Carla: não está no rateio, o gasto atribuído a ela é zero.
        $this->expense($this->group, $this->ana, [$this->bruno, $this->carla], 200, '2026-12-12');

        $anaItems = $this->dezembro($this->ana);

        $this->assertCount(1, $anaItems);
        $this->assertSame(10000, $anaItems[0]['share_cents']);
        $this->assertCount(2, $this->dezembro($this->bruno));
    }

    public function test_paying_or_receiving_the_settlement_does_not_change_the_share(): void
    {
        $expense = $this->expense($this->group, $this->ana, [$this->ana, $this->bruno, $this->carla], 300, '2026-12-10');
        $this->quota($expense, '2026-12-10', 300, 1, ['paid' => true, 'paid_at' => now(), 'paid_by' => $this->ana->id]);

        $this->assertSame(10000, $this->dezembro($this->bruno)[0]['share_cents']);
    }

    public function test_each_installment_enters_once_in_the_month_of_its_expected_date_with_the_full_share(): void
    {
        // R$ 360 em 3 parcelas de R$ 120, divididas entre 3: cota de R$ 40 por parcela.
        $expense = $this->expense($this->group, $this->ana, [$this->ana, $this->bruno, $this->carla], 360, '2026-10-05', 'IN_INSTALLMENTS', 3);
        $this->quota($expense, '2026-10-05', 120, 1);
        $second = $this->quota($expense, '2026-11-05', 120, 2, ['paid' => true, 'paid_at' => now(), 'paid_by' => $this->ana->id]);
        $this->quota($expense, '2026-12-05', 120, 3, ['born_paid' => true, 'paid' => true, 'paid_at' => now(), 'paid_by' => $this->ana->id]);

        // Um adiantamento aceito da segunda parcela do Bruno: Pix e aceite não geram lançamento nem mudam a cota.
        QuotaPrepayment::factory()->create([
            'group_id' => $this->group->id,
            'expense_id' => $expense->id,
            'quota_id' => $second->id,
            'user_id' => $this->bruno->id,
            'creditor_id' => $this->ana->id,
            'cycle_start' => '2026-11-01',
            'amount' => 40,
            'accepted_at' => now(),
        ]);

        $service = app(PersonalSpendingService::class);

        foreach ([['2026-10-01', '2026-10-31', 1], ['2026-11-01', '2026-11-30', 2], ['2026-12-01', '2026-12-31', 3]] as [$from, $to, $number]) {
            $items = $service->liveOccurrences($this->bruno, Carbon::parse($from), Carbon::parse($to))->all();

            $this->assertCount(1, $items, "mês de {$from}");
            $this->assertSame(4000, $items[0]['share_cents'], "mês de {$from}");
            $this->assertSame(['number' => $number, 'total' => 3], $items[0]['installment']);
        }
    }

    public function test_a_fixed_expense_is_projected_each_month_and_a_frozen_occurrence_keeps_its_value(): void
    {
        $fixed = $this->expense($this->group, $this->ana, [$this->ana, $this->bruno], 600, '2026-10-15', 'FIXED');
        $this->quota($fixed, '2026-10-15', 600, 1);
        // Dezembro já foi congelado com outro valor (a despesa foi editada depois).
        $this->quota($fixed, '2026-12-15', 800, 2);

        $service = app(PersonalSpendingService::class);

        $november = $service->liveOccurrences($this->bruno, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'))->all();
        $december = $service->liveOccurrences($this->bruno, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'))->all();

        $this->assertCount(1, $november);
        $this->assertSame(30000, $november[0]['share_cents']);
        $this->assertSame('2026-11-15', $november[0]['date']);
        $this->assertCount(1, $december);
        $this->assertSame(40000, $december[0]['share_cents']);
    }

    public function test_a_fixed_expense_stops_when_its_recurrence_ends(): void
    {
        $this->expense($this->group, $this->ana, [$this->ana, $this->bruno], 600, '2026-09-20', 'FIXED', 1, [
            'fixed_recurrence_ends_at' => '2026-12-01',
        ]);

        $service = app(PersonalSpendingService::class);

        $this->assertCount(1, $service->liveOccurrences($this->bruno, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')));
        $this->assertCount(0, $this->dezembro($this->bruno));
    }

    public function test_a_fixed_expense_on_the_31st_falls_on_the_last_day_of_a_shorter_month(): void
    {
        $this->expense($this->group, $this->ana, [$this->ana, $this->bruno], 600, '2026-10-31', 'FIXED');

        $items = app(PersonalSpendingService::class)
            ->liveOccurrences($this->bruno, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'))
            ->all();

        $this->assertSame('2026-11-30', $items[0]['date']);
    }

    public function test_a_deleted_expense_does_not_count(): void
    {
        $this->expense($this->group, $this->ana, [$this->ana, $this->bruno], 100, '2026-12-10', 'IN_CASH', 1, ['deleted' => true]);

        $this->assertCount(0, $this->dezembro($this->bruno));
    }

    public function test_someone_who_left_the_group_sees_nothing_even_though_the_payer_row_remains(): void
    {
        $this->expense($this->group, $this->ana, [$this->ana, $this->bruno], 100, '2026-12-10');
        $this->assertCount(1, $this->dezembro($this->bruno));

        $this->group->members()->detach($this->bruno->id);

        $this->assertCount(0, $this->dezembro($this->bruno));
        // Quem ficou continua vendo a própria cota.
        $this->assertCount(1, $this->dezembro($this->ana));
    }

    public function test_a_deleted_group_does_not_count(): void
    {
        $this->expense($this->group, $this->ana, [$this->ana, $this->bruno], 100, '2026-12-10');

        $this->group->update(['deleted' => true]);

        $this->assertCount(0, $this->dezembro($this->bruno));
    }

    public function test_an_expense_the_user_does_not_take_part_in_is_never_returned(): void
    {
        $this->expense($this->group, $this->ana, [$this->ana, $this->bruno], 100, '2026-12-10');

        $this->assertCount(0, $this->dezembro($this->carla));
    }

    public function test_the_occurrences_of_two_groups_come_with_their_own_origin(): void
    {
        $second = $this->groupOf('Viagem', [$this->ana, $this->bruno]);
        $this->expense($this->group, $this->ana, [$this->ana, $this->bruno], 200, '2026-12-03');
        $this->expense($second, $this->bruno, [$this->ana, $this->bruno], 160, '2026-12-04');

        $items = collect($this->dezembro($this->ana))->keyBy('group_name');

        $this->assertSame(10000, $items['Casa']['share_cents']);
        $this->assertSame(8000, $items['Viagem']['share_cents']);
    }

    public function test_a_user_without_groups_gets_an_empty_result(): void
    {
        $alone = User::factory()->create();

        $this->assertSame([], $this->dezembro($alone));
    }
}
