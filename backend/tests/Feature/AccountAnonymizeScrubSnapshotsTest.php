<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\GroupCycleSnapshot;
use App\Models\User;
use App\Services\AccountLifecycleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * TASK-876 (feature 20261116-exclusao-de-conta, plan §3.1, D3-B): o `anonymize` troca o nome dela, nos
 * `ex_group_cycle_snapshots` dos grupos em que ela esteve, pelo rótulo único. Valores, acertos e os dados dos
 * outros ficam iguais. Atrás de `config('account.scrub_snapshots')`.
 */
class AccountAnonymizeScrubSnapshotsTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

    private string $label;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->create(['name' => 'Ana Souza']);
        $this->bruno = User::factory()->create(['name' => 'Bruno Lima']);
        $this->label = 'Conta excluída #'.$this->ana->id;
    }

    private function snapshot(Group $group, string $start = '2026-10-01'): GroupCycleSnapshot
    {
        $anaId = $this->ana->id;
        $brunoId = $this->bruno->id;

        return GroupCycleSnapshot::create([
            'group_id' => $group->id,
            'cycle_start' => $start,
            'cycle_end' => date('Y-m-t', strtotime($start)),
            'totals' => ['pending' => 0, 'paid' => 90.0],
            'balances' => [
                ['user_id' => $anaId, 'name' => 'Ana Souza', 'avatarUrl' => 'http://x/a.png', 'balance' => -45.0],
                ['user_id' => $brunoId, 'name' => 'Bruno Lima', 'avatarUrl' => 'http://x/b.png', 'balance' => 45.0],
            ],
            'expenses' => [[
                'id' => 1, 'description' => 'Mercado', 'value' => 90.0, 'paid' => true,
                'payerName' => 'Bruno Lima', 'payerAvatarUrl' => 'http://x/b.png', 'userPayerId' => $brunoId,
                'participants' => ['Ana Souza', 'Bruno Lima'],
                'participantDetails' => [
                    ['id' => $anaId, 'name' => 'Ana Souza', 'avatarUrl' => 'http://x/a.png'],
                    ['id' => $brunoId, 'name' => 'Bruno Lima', 'avatarUrl' => 'http://x/b.png'],
                ],
            ]],
            'settlements' => [['from' => $anaId, 'to' => $brunoId, 'amount' => 45.0]],
            'settled_at' => now(),
        ]);
    }

    private function member(string $name): Group
    {
        $group = Group::create(['name' => $name, 'created_by' => $this->bruno->id]);
        $group->members()->attach([$this->ana->id, $this->bruno->id]);

        return $group;
    }

    private function anonymizeIt(): void
    {
        app(AccountLifecycleService::class)->anonymize($this->ana);
    }

    public function test_replaces_her_name_in_the_sealed_snapshots_of_her_groups_and_keeps_the_rest(): void
    {
        $snapshot = $this->snapshot($this->member('Casa'));
        $before = $snapshot->fresh();

        $this->anonymizeIt();

        $after = $snapshot->fresh();
        $this->assertSame($this->label, $after->balances[0]['name']);
        $this->assertNull($after->balances[0]['avatarUrl']);
        $this->assertSame($this->label, $after->expenses[0]['participantDetails'][0]['name']);
        $this->assertSame($this->label, $after->expenses[0]['participants'][0]);
        // Valores, ids, acertos e os dados do Bruno: iguais.
        $this->assertSame($before->balances[0]['balance'], $after->balances[0]['balance']);
        $this->assertSame($before->balances[1], $after->balances[1]);
        $this->assertSame($before->expenses[0]['payerName'], $after->expenses[0]['payerName']);
        $this->assertSame($before->expenses[0]['participantDetails'][1], $after->expenses[0]['participantDetails'][1]);
        $this->assertSame($before->settlements, $after->settlements);
        $this->assertSame($before->totals, $after->totals);
    }

    public function test_covers_a_group_she_left_earlier_but_where_she_paid_or_took_part(): void
    {
        $group = Group::create(['name' => 'Antigo', 'created_by' => $this->bruno->id]);
        $group->members()->attach([$this->bruno->id]);
        $expense = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-10-03', 'description' => 'Velha',
            'expense_type' => 'IN_CASH', 'installments' => 1, 'total_value' => 90, 'group_id' => $group->id,
            'user_creator_id' => $this->bruno->id, 'user_payer_id' => $this->bruno->id, 'deleted' => false,
        ]);
        $expense->payers()->sync([$this->ana->id, $this->bruno->id]);
        $snapshot = $this->snapshot($group);

        $this->anonymizeIt();

        $this->assertSame($this->label, $snapshot->fresh()->balances[0]['name']);
    }

    public function test_a_group_she_never_touched_is_not_changed_even_with_the_same_name(): void
    {
        $stranger = Group::create(['name' => 'Alheio', 'created_by' => $this->bruno->id]);
        $stranger->members()->attach([$this->bruno->id]);
        $snapshot = $this->snapshot($stranger);
        $before = $snapshot->fresh()->only(['balances', 'expenses', 'settlements', 'totals']);

        $this->anonymizeIt();

        $this->assertSame($before, $snapshot->fresh()->only(['balances', 'expenses', 'settlements', 'totals']));
    }

    public function test_with_the_configuration_off_no_snapshot_changes(): void
    {
        config(['account.scrub_snapshots' => false]);
        $snapshot = $this->snapshot($this->member('Casa'));
        $before = $snapshot->fresh()->only(['balances', 'expenses', 'settlements', 'totals']);

        $this->anonymizeIt();

        $this->assertSame($before, $snapshot->fresh()->only(['balances', 'expenses', 'settlements', 'totals']));
    }

    public function test_dry_run_and_blocking_do_not_change_snapshots(): void
    {
        $group = $this->member('Casa');
        $snapshot = $this->snapshot($group);
        $before = $snapshot->fresh()->only(['balances', 'expenses']);

        app(AccountLifecycleService::class)->anonymize($this->ana, dryRun: true);

        $this->assertSame($before, $snapshot->fresh()->only(['balances', 'expenses']));
    }
}
