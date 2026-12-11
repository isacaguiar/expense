<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\GroupCycleSnapshot;
use App\Models\User;
use App\Services\CycleSummaryService;
use App\Services\PersonalSpendingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Ciclo selado e snapshot antigo em "Meus gastos" (feature 20261206-controle-de-gastos-pessoais, plan §2.1
 * passos 4 e 5, TASK-711). Cobre CA-05: a despesa aberta reflete a correção, o ciclo selado preserva a cota
 * registrada, e uma cota legada ambígua jamais é atribuída por suposição.
 */
class PersonalSpendingServiceSealedCyclesTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

    private Group $group;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = User::factory()->create(['name' => 'Ana Silva']);
        $this->bruno = User::factory()->create(['name' => 'Bruno Costa']);
        $this->group = $this->groupOf('Casa', [$this->ana, $this->bruno]);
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
    private function expense(Group $group, array $participants, float $total, string $date): Expense
    {
        $expense = Expense::create([
            'create_date' => now(),
            'date_payment' => $date,
            'description' => 'Despesa '.$date,
            'expense_type' => 'IN_CASH',
            'installments' => 1,
            'total_value' => $total,
            'group_id' => $group->id,
            'user_creator_id' => $participants[0]->id,
            'user_payer_id' => $participants[0]->id,
            'deleted' => false,
        ]);
        $expense->payers()->sync(array_map(fn (User $user) => $user->id, $participants));

        return $expense;
    }

    /**
     * Sela o ciclo como o sistema sela: foto do `compute()` com `settled_at`.
     */
    private function seal(Group $group, string $start, string $end): GroupCycleSnapshot
    {
        $summary = app(CycleSummaryService::class)->compute($group, Carbon::parse($start), Carbon::parse($end));

        return GroupCycleSnapshot::create([
            'group_id' => $group->id,
            'cycle_start' => $start,
            'cycle_end' => $end,
            'totals' => $summary['totals'],
            'expenses' => $summary['expenses'],
            'balances' => $summary['balances'],
            'settlements' => $summary['settlements'],
            'settled_at' => now(),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function occurrences(User $user, string $from, string $to): array
    {
        return app(PersonalSpendingService::class)
            ->occurrences($user, Carbon::parse($from), Carbon::parse($to))
            ->sortBy('date')
            ->values()
            ->all();
    }

    public function test_a_sealed_cycle_keeps_the_recorded_share_after_the_expense_is_edited_and_counts_once(): void
    {
        $expense = $this->expense($this->group, [$this->ana, $this->bruno], 200, '2026-11-10');
        $this->seal($this->group, '2026-11-01', '2026-11-30');

        // Depois do selo a despesa é editada: o histórico não muda.
        $expense->update(['total_value' => 900]);

        $items = $this->occurrences($this->bruno, '2026-11-01', '2026-11-30');

        $this->assertCount(1, $items);
        $this->assertSame(10000, $items[0]['share_cents']);
        $this->assertTrue($items[0]['sealed']);
    }

    public function test_an_open_cycle_reflects_the_correction_while_the_sealed_one_does_not(): void
    {
        $sealed = $this->expense($this->group, [$this->ana, $this->bruno], 200, '2026-11-10');
        $open = $this->expense($this->group, [$this->ana, $this->bruno], 200, '2026-12-10');
        $this->seal($this->group, '2026-11-01', '2026-11-30');

        $sealed->update(['total_value' => 900]);
        $open->update(['total_value' => 900]);

        $november = $this->occurrences($this->bruno, '2026-11-01', '2026-11-30');
        $december = $this->occurrences($this->bruno, '2026-12-01', '2026-12-31');

        $this->assertSame(10000, $november[0]['share_cents']);
        $this->assertTrue($november[0]['sealed']);
        $this->assertSame(45000, $december[0]['share_cents']);
        $this->assertFalse($december[0]['sealed']);
    }

    public function test_a_month_crossing_a_sealed_cycle_takes_each_occurrence_from_one_source_only(): void
    {
        $inside = $this->expense($this->group, [$this->ana, $this->bruno], 200, '2026-12-10');
        $this->expense($this->group, [$this->ana, $this->bruno], 80, '2026-12-25');
        // Ciclo de 20/11 a 19/12 selado: dezembro tem uma parte nele e outra fora dele.
        $this->seal($this->group, '2026-11-20', '2026-12-19');
        $inside->update(['total_value' => 600]);

        $items = $this->occurrences($this->bruno, '2026-12-01', '2026-12-31');

        $this->assertCount(2, $items);
        $this->assertSame(['2026-12-10', '2026-12-25'], array_column($items, 'date'));
        $this->assertSame([10000, 4000], array_column($items, 'share_cents'));
        $this->assertSame([true, false], array_column($items, 'sealed'));
    }

    public function test_the_snapshot_boundary_wins_even_if_the_closing_day_changes_after_sealing(): void
    {
        $this->expense($this->group, [$this->ana, $this->bruno], 200, '2026-12-10');
        $this->seal($this->group, '2026-11-20', '2026-12-19');

        $this->group->update(['closing_day' => 5]);

        $items = $this->occurrences($this->bruno, '2026-12-01', '2026-12-31');

        $this->assertCount(1, $items);
        $this->assertTrue($items[0]['sealed']);
    }

    public function test_an_expense_deleted_after_the_seal_stays_in_the_historical_month(): void
    {
        $expense = $this->expense($this->group, [$this->ana, $this->bruno], 200, '2026-11-10');
        $this->seal($this->group, '2026-11-01', '2026-11-30');

        $expense->update(['deleted' => true]);

        $this->assertCount(1, $this->occurrences($this->bruno, '2026-11-01', '2026-11-30'));
    }

    public function test_a_cycle_without_settled_at_is_not_historical_and_is_computed_live(): void
    {
        $expense = $this->expense($this->group, [$this->ana, $this->bruno], 200, '2026-11-10');
        $snapshot = $this->seal($this->group, '2026-11-01', '2026-11-30');
        $snapshot->update(['settled_at' => null]);

        $expense->update(['total_value' => 900]);

        $items = $this->occurrences($this->bruno, '2026-11-01', '2026-11-30');

        $this->assertSame(45000, $items[0]['share_cents']);
        $this->assertFalse($items[0]['sealed']);
    }

    public function test_two_overlapping_sealed_cycles_count_an_occurrence_once(): void
    {
        $this->expense($this->group, [$this->ana, $this->bruno], 200, '2026-12-10');
        // O `closing_day` mudou e os ciclos selados se sobrepõem em 10/12.
        $this->seal($this->group, '2026-11-20', '2026-12-19');
        $this->seal($this->group, '2026-12-01', '2026-12-31');

        $this->assertCount(1, $this->occurrences($this->bruno, '2026-12-01', '2026-12-31'));
    }

    public function test_a_sealed_cycle_of_a_group_the_user_left_is_not_returned(): void
    {
        $this->expense($this->group, [$this->ana, $this->bruno], 200, '2026-11-10');
        $this->seal($this->group, '2026-11-01', '2026-11-30');

        $this->group->members()->detach($this->bruno->id);

        $this->assertSame([], $this->occurrences($this->bruno, '2026-11-01', '2026-11-30'));
        $this->assertCount(1, $this->occurrences($this->ana, '2026-11-01', '2026-11-30'));
    }

    public function test_a_sealed_cycle_does_not_leak_expenses_the_user_did_not_take_part_in(): void
    {
        $carla = User::factory()->create(['name' => 'Carla Dias']);
        $this->group->members()->attach($carla->id);
        $this->expense($this->group, [$this->ana, $carla], 200, '2026-11-10');
        $this->seal($this->group, '2026-11-01', '2026-11-30');

        $this->assertSame([], $this->occurrences($this->bruno, '2026-11-01', '2026-11-30'));
    }

    /**
     * Snapshot de antes de `participantDetails`: só traz os nomes dos participantes.
     *
     * @param  array<int, string>  $names
     */
    private function legacySnapshot(array $names, float $value = 200, ?float $valuePerPerson = null): GroupCycleSnapshot
    {
        $row = [
            'id' => 9001,
            'description' => 'Despesa antiga',
            'date' => '2026-11-10',
            'value' => $value,
            'paid' => true,
            'bornPaid' => false,
            'participants' => $names,
            'expenseType' => 'IN_CASH',
            'totalValue' => $value,
        ];

        if ($valuePerPerson !== null) {
            $row['valuePerPerson'] = $valuePerPerson;
        }

        return GroupCycleSnapshot::create([
            'group_id' => $this->group->id,
            'cycle_start' => '2026-11-01',
            'cycle_end' => '2026-11-30',
            'totals' => [],
            'expenses' => [$row],
            'balances' => [],
            'settlements' => [],
            'settled_at' => now(),
        ]);
    }

    public function test_a_legacy_snapshot_row_is_attributed_when_the_name_is_unique_and_proven(): void
    {
        $this->legacySnapshot(['Ana Silva', 'Bruno Costa']);

        $items = $this->occurrences($this->bruno, '2026-11-01', '2026-11-30');

        $this->assertCount(1, $items);
        // Sem `valuePerPerson` no snapshot antigo: valor ÷ participantes.
        $this->assertSame(10000, $items[0]['share_cents']);
        $this->assertSame(2, $items[0]['participants']);
        $this->assertTrue($items[0]['sealed']);
    }

    public function test_a_legacy_snapshot_row_uses_the_recorded_value_per_person_when_it_exists(): void
    {
        $this->legacySnapshot(['Ana Silva', 'Bruno Costa'], 200, 99.5);

        $this->assertSame(9950, $this->occurrences($this->bruno, '2026-11-01', '2026-11-30')[0]['share_cents']);
    }

    public function test_a_legacy_snapshot_row_is_never_attributed_when_the_name_is_ambiguous(): void
    {
        // Um homônimo do Bruno entra no grupo depois: o nome deixa de identificar alguém.
        $twin = User::factory()->create(['name' => 'Bruno Costa']);
        $this->group->members()->attach($twin->id);
        $this->legacySnapshot(['Ana Silva', 'Bruno Costa']);

        $this->assertSame([], $this->occurrences($this->bruno, '2026-11-01', '2026-11-30'));
        $this->assertSame([], $this->occurrences($twin, '2026-11-01', '2026-11-30'));
    }

    public function test_a_legacy_snapshot_row_is_not_attributed_when_the_name_repeats_in_the_expense(): void
    {
        $this->legacySnapshot(['Ana Silva', 'Bruno Costa', 'Bruno Costa']);

        $this->assertSame([], $this->occurrences($this->bruno, '2026-11-01', '2026-11-30'));
    }

    public function test_a_legacy_snapshot_row_is_not_attributed_when_the_user_name_is_not_in_it(): void
    {
        $this->legacySnapshot(['Ana Silva', 'Alguém que saiu']);

        $this->assertSame([], $this->occurrences($this->bruno, '2026-11-01', '2026-11-30'));
    }
}
