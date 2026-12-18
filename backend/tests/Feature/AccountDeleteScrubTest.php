<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Notification;
use App\Models\User;
use App\Services\AccountLifecycleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * TASK-892 (feature 20261116-exclusao-de-conta, plan §3.1, R12): o nome dela some das notificações dos outros.
 * `data.actorName`, `data.debtorName` e `data.paidByName` iguais ao nome antigo, nas notificações dos grupos dela,
 * viram o rótulo. Notificação de outro grupo, ou chave com outro valor, não muda.
 */
class AccountDeleteScrubTest extends TestCase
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

    private function group(array $members): Group
    {
        $group = Group::create(['name' => 'G', 'created_by' => $this->bruno->id]);
        $group->members()->attach($members);

        return $group;
    }

    private function note(Group $group, array $data, ?User $to = null): Notification
    {
        return Notification::create(['user_id' => ($to ?? $this->bruno)->id, 'type' => 'x', 'group_id' => $group->id, 'data' => $data]);
    }

    public function test_replaces_the_three_keys_when_equal_to_her_old_name_in_her_groups(): void
    {
        $mine = $this->group([$this->ana->id, $this->bruno->id]);
        $n = $this->note($mine, [
            'actorName' => 'Ana Souza', 'debtorName' => 'Ana Souza', 'paidByName' => 'Ana Souza',
            'amount' => 10, 'description' => 'Mercado',
        ]);

        app(AccountLifecycleService::class)->anonymize($this->ana);

        $data = $n->fresh()->data;
        $this->assertSame($this->label, $data['actorName']);
        $this->assertSame($this->label, $data['debtorName']);
        $this->assertSame($this->label, $data['paidByName']);
        $this->assertSame(10, $data['amount']);
        $this->assertSame('Mercado', $data['description']);
    }

    public function test_keys_with_another_value_and_missing_keys_are_untouched(): void
    {
        $mine = $this->group([$this->ana->id, $this->bruno->id]);
        $n = $this->note($mine, ['actorName' => 'Bruno Lima', 'debtorName' => 'Ana Souza']);

        app(AccountLifecycleService::class)->anonymize($this->ana);

        $data = $n->fresh()->data;
        $this->assertSame('Bruno Lima', $data['actorName']);
        $this->assertSame($this->label, $data['debtorName']);
        $this->assertArrayNotHasKey('paidByName', $data);
    }

    public function test_a_notification_of_another_group_with_the_same_name_is_untouched(): void
    {
        $this->group([$this->ana->id, $this->bruno->id]);
        $other = Group::create(['name' => 'Outro', 'created_by' => $this->bruno->id]);
        $other->members()->attach([$this->bruno->id]);
        $n = $this->note($other, ['actorName' => 'Ana Souza']);

        app(AccountLifecycleService::class)->anonymize($this->ana);

        $this->assertSame('Ana Souza', $n->fresh()->data['actorName']);
    }

    public function test_after_the_deletion_no_notification_of_her_groups_has_the_old_name(): void
    {
        $mine = $this->group([$this->ana->id, $this->bruno->id]);
        $carla = User::factory()->create();
        $mine->members()->attach($carla->id);
        foreach (['actorName', 'debtorName', 'paidByName'] as $key) {
            $this->note($mine, [$key => 'Ana Souza'], $carla);
        }

        app(AccountLifecycleService::class)->anonymize($this->ana);

        $left = Notification::where('group_id', $mine->id)->get()
            ->filter(fn ($n) => in_array('Ana Souza', [$n->data['actorName'] ?? null, $n->data['debtorName'] ?? null, $n->data['paidByName'] ?? null], true));
        $this->assertCount(0, $left);
    }

    public function test_dry_run_changes_nothing(): void
    {
        $mine = $this->group([$this->ana->id, $this->bruno->id]);
        $n = $this->note($mine, ['actorName' => 'Ana Souza']);

        app(AccountLifecycleService::class)->anonymize($this->ana, dryRun: true);

        $this->assertSame('Ana Souza', $n->fresh()->data['actorName']);
    }
}
