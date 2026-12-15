<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupMemberResponsible;
use App\Services\MemberExitBlockers;
use App\Services\MemberExitService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsPurchaseScenarios;
use Tests\TestCase;

/**
 * A parte da saída de grupo que roda sob o lock, extraída de `GroupMemberController::destroy` (feature
 * 20261116-exclusao-de-conta, TASK-858, plan §3). Quem chama já travou o grupo e já checou permissão; o serviço
 * confere os bloqueios e, só sem eles, grava. A exclusão de conta o reusa a cada grupo da pessoa.
 */
class MemberExitServiceTest extends TestCase
{
    use BuildsPurchaseScenarios;
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function exit(Group $group, int $userId): array
    {
        return DB::transaction(fn () => app(MemberExitService::class)->exit(Group::lockForUpdate()->find($group->id), $userId));
    }

    public function test_exiting_removes_the_pivot_and_both_directions_of_who_pays_for_whom(): void
    {
        ['group' => $group, 'users' => [$ana, $bruno, $carla]] = $this->makeGroup(3);
        GroupMemberResponsible::create(['group_id' => $group->id, 'user_id' => $bruno->id, 'responsible_user_id' => $ana->id, 'created_by' => $bruno->id]);
        GroupMemberResponsible::create(['group_id' => $group->id, 'user_id' => $ana->id, 'responsible_user_id' => $carla->id, 'created_by' => $ana->id]);
        GroupMemberResponsible::create(['group_id' => $group->id, 'user_id' => $bruno->id, 'responsible_user_id' => $carla->id, 'created_by' => $bruno->id]);

        $this->assertSame([], $this->exit($group, $ana->id));

        $this->assertFalse($group->members()->where('user_id', $ana->id)->exists());
        $this->assertTrue($group->members()->where('user_id', $bruno->id)->exists());
        $this->assertSame(1, GroupMemberResponsible::where('group_id', $group->id)->count(), 'só o vínculo que não envolve a Ana resta');
        $this->assertFalse($group->fresh()->deleted);
    }

    public function test_the_last_member_leaving_marks_the_group_as_deleted_without_deleting_rows(): void
    {
        ['group' => $group, 'users' => [$ana]] = $this->makeGroup(1);

        $this->assertSame([], $this->exit($group, $ana->id));

        $this->assertTrue((bool) $group->fresh()->deleted);
        $this->assertDatabaseHas('ex_groups', ['id' => $group->id]);
    }

    public function test_a_blocked_exit_returns_the_blockers_and_writes_nothing(): void
    {
        Carbon::setTestNow('2026-10-15 12:00:00');
        ['group' => $group, 'users' => [$creditor, $debtor]] = $this->makeGroup(2);
        $expense = $this->makePurchase($group, $creditor, [$creditor, $debtor], 'IN_INSTALLMENTS', 200.00, '2026-12-10', 2);
        GroupMemberResponsible::create(['group_id' => $group->id, 'user_id' => $debtor->id, 'responsible_user_id' => $creditor->id, 'created_by' => $debtor->id]);

        $blocking = $this->exit($group, $creditor->id);

        $this->assertCount(1, $blocking);
        $this->assertSame($expense->id, $blocking[0]['expense_id']);
        $this->assertSame(MemberExitBlockers::CREDITOR_OPEN_QUOTAS, $blocking[0]['reason']);
        $this->assertTrue($group->members()->where('user_id', $creditor->id)->exists());
        $this->assertSame(1, GroupMemberResponsible::where('group_id', $group->id)->count());
        $this->assertFalse((bool) $group->fresh()->deleted);
    }
}
