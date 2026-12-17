<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\GroupInvitation;
use App\Models\GroupMemberResponsible;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserPreCreate;
use App\Services\AccountLifecycleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * TASK-873 (feature 20261116-exclusao-de-conta, plan §3, R2 a R4): a fase 2 do `anonymize`, parte dos grupos e dos
 * dados pessoais soltos. Tira a conta de todos os grupos pela saída, solta `created_by` e apaga notificações,
 * convites pendentes e pré-cadastro. Despesas, parcelas e o adiantamento não são tocados.
 */
class AccountAnonymizeLeavesGroupsTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

    private User $carla;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->create();
        $this->bruno = User::factory()->create();
        $this->carla = User::factory()->create();
    }

    private function group(string $name, array $members, ?User $creator = null): Group
    {
        $group = Group::create(['name' => $name, 'created_by' => ($creator ?? $this->bruno)->id]);
        $group->members()->attach($members);

        return $group;
    }

    private function anonymizeIt(?User $user = null, bool $dryRun = false): array
    {
        return app(AccountLifecycleService::class)->anonymize($user ?? $this->ana, $dryRun);
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        $counts = [];
        foreach (DB::select('SHOW TABLES') as $row) {
            $table = array_values((array) $row)[0];
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }

    private function isMember(Group $group, User $user): bool
    {
        return DB::table('ex_groups_members')->where('group_id', $group->id)->where('user_id', $user->id)->exists();
    }

    public function test_leaves_every_group_and_marks_the_empty_one_deleted(): void
    {
        $shared = $this->group('Casa', [$this->ana->id, $this->bruno->id]);
        $alone = $this->group('So ela', [$this->ana->id], $this->ana);

        $this->anonymizeIt();

        $this->assertFalse($this->isMember($shared, $this->ana));
        $this->assertTrue($this->isMember($shared, $this->bruno));
        $this->assertFalse((bool) $shared->fresh()->deleted);
        $this->assertFalse($this->isMember($alone, $this->ana));
        $this->assertTrue((bool) $alone->fresh()->deleted);
    }

    public function test_clears_who_pays_for_whom_in_both_directions(): void
    {
        $group = $this->group('Casa', [$this->ana->id, $this->bruno->id, $this->carla->id]);
        GroupMemberResponsible::create(['group_id' => $group->id, 'user_id' => $this->ana->id, 'responsible_user_id' => $this->bruno->id]);
        GroupMemberResponsible::create(['group_id' => $group->id, 'user_id' => $this->carla->id, 'responsible_user_id' => $this->ana->id]);
        GroupMemberResponsible::create(['group_id' => $group->id, 'user_id' => $this->carla->id, 'responsible_user_id' => $this->bruno->id]);

        $this->anonymizeIt();

        $this->assertSame(0, GroupMemberResponsible::where('user_id', $this->ana->id)->orWhere('responsible_user_id', $this->ana->id)->count());
        $this->assertSame(1, GroupMemberResponsible::where('group_id', $group->id)->count());
    }

    public function test_releases_created_by_of_groups_that_go_on(): void
    {
        $goes = $this->group('Segue', [$this->ana->id, $this->bruno->id], $this->ana);
        $leftBefore = $this->group('Ja saiu', [$this->bruno->id], $this->ana);
        $others = $this->group('De outro', [$this->bruno->id], $this->bruno);

        $this->anonymizeIt();

        $this->assertNull($goes->fresh()->created_by);
        $this->assertNull($leftBefore->fresh()->created_by);
        $this->assertSame($this->bruno->id, $others->fresh()->created_by);
    }

    public function test_deletes_notifications_pending_invitations_and_pre_registrations(): void
    {
        $group = $this->group('Casa', [$this->bruno->id]);
        Notification::create(['user_id' => $this->ana->id, 'type' => 'x', 'group_id' => $group->id, 'data' => []]);
        Notification::create(['user_id' => $this->bruno->id, 'type' => 'x', 'group_id' => $group->id, 'data' => []]);
        $pending = GroupInvitation::create(['group_id' => $group->id, 'user_id' => $this->ana->id, 'invited_by' => $this->bruno->id, 'status' => GroupInvitation::STATUS_PENDING, 'expires_at' => now()->addDay()]);
        $other = $this->group('Outro grupo', [$this->bruno->id]);
        $declined = GroupInvitation::create(['group_id' => $other->id, 'user_id' => $this->ana->id, 'invited_by' => $this->bruno->id, 'status' => GroupInvitation::STATUS_DECLINED, 'expires_at' => now()->addDay()]);
        $forOther = GroupInvitation::create(['group_id' => $group->id, 'user_id' => $this->carla->id, 'invited_by' => $this->bruno->id, 'status' => GroupInvitation::STATUS_PENDING, 'expires_at' => now()->addDay()]);
        $sentByHer = GroupInvitation::create(['group_id' => $other->id, 'user_id' => $this->carla->id, 'invited_by' => $this->ana->id, 'status' => GroupInvitation::STATUS_ACCEPTED, 'expires_at' => now()->addDay()]);
        UserPreCreate::create(['name' => 'Ana', 'email' => $this->ana->email, 'password' => 'x', 'code_hash' => 'c', 'handle_hash' => 'h', 'expires_at' => now()->addDay()]);
        UserPreCreate::create(['name' => 'Outro', 'email' => 'outro@example.com', 'password' => 'x', 'code_hash' => 'c', 'handle_hash' => 'h2', 'expires_at' => now()->addDay()]);

        $this->anonymizeIt();

        $this->assertSame(0, Notification::where('user_id', $this->ana->id)->count());
        $this->assertSame(1, Notification::where('user_id', $this->bruno->id)->count());
        $this->assertNull(GroupInvitation::find($pending->id));
        $this->assertNotNull(GroupInvitation::find($declined->id));
        $this->assertNotNull(GroupInvitation::find($forOther->id));
        $this->assertNotNull(GroupInvitation::find($sentByHer->id));
        $this->assertSame(0, UserPreCreate::where('email', $this->ana->email)->count());
        $this->assertSame(1, UserPreCreate::where('email', 'outro@example.com')->count());
    }

    public function test_does_not_touch_expenses_quotas_or_the_prepayment(): void
    {
        $group = $this->group('Casa', [$this->ana->id, $this->bruno->id]);
        $expense = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-12-03', 'description' => 'Mercado',
            'expense_type' => 'IN_CASH', 'installments' => 1, 'total_value' => 100, 'group_id' => $group->id,
            'user_creator_id' => $this->bruno->id, 'user_payer_id' => $this->bruno->id, 'deleted' => false,
        ]);
        $expense->payers()->sync([$this->ana->id, $this->bruno->id]);
        $expense->quotas()->create(['date_expected' => '2026-12-10', 'number' => 1, 'paid' => true, 'value_quota' => 50]);
        $before = $this->counts();

        $this->anonymizeIt();

        $after = $this->counts();
        foreach (['ex_expenses', 'ex_expenses_quotas', 'ex_quota_prepayments', 'ex_groups', 'ex_users'] as $table) {
            if (isset($before[$table])) {
                $this->assertSame($before[$table], $after[$table], $table);
            }
        }
        $this->assertSame(1, Expense::where('id', $expense->id)->count());
    }

    public function test_blocking_changes_nothing(): void
    {
        $group = $this->group('Casa', [$this->ana->id, $this->bruno->id], $this->ana);
        $expense = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-12-03', 'description' => 'Aluguel',
            'expense_type' => 'IN_CASH', 'installments' => 1, 'total_value' => 100, 'group_id' => $group->id,
            'user_creator_id' => $this->ana->id, 'user_payer_id' => $this->ana->id, 'deleted' => false,
        ]);
        $expense->payers()->sync([$this->ana->id, $this->bruno->id]);
        $expense->quotas()->create(['date_expected' => '2026-12-10', 'number' => 1, 'paid' => false, 'value_quota' => 50]);
        Notification::create(['user_id' => $this->ana->id, 'type' => 'x', 'group_id' => $group->id, 'data' => []]);
        $before = $this->counts();

        $report = $this->anonymizeIt();

        $this->assertNotEmpty($report['blocking']);
        $this->assertSame($before, $this->counts());
        $this->assertTrue($this->isMember($group, $this->ana));
        $this->assertSame($this->ana->id, $group->fresh()->created_by);
    }

    public function test_dry_run_writes_nothing(): void
    {
        $group = $this->group('Casa', [$this->ana->id, $this->bruno->id], $this->ana);
        Notification::create(['user_id' => $this->ana->id, 'type' => 'x', 'group_id' => $group->id, 'data' => []]);
        $before = $this->counts();

        $report = $this->anonymizeIt(dryRun: true);

        $this->assertSame($before, $this->counts());
        $this->assertSame(1, $report['groups_count']);
        $this->assertSame(1, $report['counts']['notifications']);
    }

    public function test_a_second_run_finds_nothing_to_leave(): void
    {
        $this->group('Casa', [$this->ana->id, $this->bruno->id]);

        $this->anonymizeIt();
        $second = $this->anonymizeIt();

        $this->assertSame(0, $second['groups_count']);
        $this->assertSame([], $second['blocking']);
    }
}
