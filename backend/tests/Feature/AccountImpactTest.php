<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\User;
use App\Services\MemberExitBlockers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * TASK-872 (feature 20261116-exclusao-de-conta, plan §4 e C6): `GET /api/user/account-impact`, o que a
 * exclusão encontraria hoje, sem gravar e sem travar.
 */
class AccountImpactTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->ana = User::factory()->create();
        $this->bruno = User::factory()->create();
    }

    private function freshRequest(): void
    {
        auth()->forgetGuards();
        app('tymon.jwt')->unsetToken();
        auth()->shouldUse('api');
    }

    private function impact(User $user)
    {
        $token = auth('api')->login($user);
        $this->freshRequest();

        return $this->withToken($token)->getJson('/api/user/account-impact');
    }

    private function group(string $name, array $members): Group
    {
        $group = Group::create(['name' => $name, 'created_by' => $this->bruno->id]);
        $group->members()->attach($members);

        return $group;
    }

    private function blockingExpense(Group $group, string $description): Expense
    {
        $expense = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-12-03', 'description' => $description,
            'expense_type' => 'IN_CASH', 'installments' => 1, 'total_value' => 100, 'group_id' => $group->id,
            'user_creator_id' => $this->ana->id, 'user_payer_id' => $this->ana->id, 'deleted' => false,
        ]);
        $expense->payers()->sync([$this->ana->id, $this->bruno->id]);
        $expense->quotas()->create(['date_expected' => '2026-12-10', 'number' => 1, 'paid' => false, 'value_quota' => 50]);

        return $expense;
    }

    private function fixedExpense(Group $group, string $description): Expense
    {
        $expense = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-12-03', 'description' => $description,
            'expense_type' => 'FIXED', 'installments' => 1, 'total_value' => 100, 'group_id' => $group->id,
            'user_creator_id' => $this->bruno->id, 'user_payer_id' => $this->bruno->id, 'deleted' => false,
        ]);
        $expense->payers()->sync([$this->ana->id, $this->bruno->id]);

        return $expense;
    }

    public function test_without_a_token_it_is_401(): void
    {
        $this->getJson('/api/user/account-impact')->assertStatus(401);
    }

    public function test_an_account_without_a_blocker_gets_an_empty_list_and_its_group_count(): void
    {
        $this->group('Casa', [$this->ana->id, $this->bruno->id]);
        $this->group('Viagem', [$this->ana->id, $this->bruno->id]);

        $this->impact($this->ana)->assertStatus(200)->assertExactJson(['groups_count' => 2, 'blocking' => []]);
    }

    public function test_it_lists_the_blockers_with_both_reasons_in_the_422_shape(): void
    {
        $g1 = $this->group('Casa', [$this->ana->id, $this->bruno->id]);
        $g2 = $this->group('Viagem', [$this->ana->id, $this->bruno->id]);
        $open = $this->blockingExpense($g1, 'Mercado');
        $fixed = $this->fixedExpense($g2, 'Aluguel');

        $response = $this->impact($this->ana)->assertStatus(200);

        $this->assertSame(2, $response->json('groups_count'));
        $this->assertSame([
            ['group_id' => $g1->id, 'group_name' => 'Casa', 'expense_id' => $open->id, 'description' => 'Mercado', 'reason' => MemberExitBlockers::CREDITOR_OPEN_QUOTAS],
            ['group_id' => $g2->id, 'group_name' => 'Viagem', 'expense_id' => $fixed->id, 'description' => 'Aluguel', 'reason' => MemberExitBlockers::ACTIVE_FIXED],
        ], $response->json('blocking'));
        // Só `blocking` e `groups_count` saem: as contagens de "Meus gastos" ficam no serviço.
        $this->assertSame(['groups_count', 'blocking'], array_keys($response->json()));
    }

    public function test_it_writes_nothing_and_does_not_lock(): void
    {
        $g = $this->group('Casa', [$this->ana->id, $this->bruno->id]);
        $this->blockingExpense($g, 'Mercado');
        $token = auth('api')->login($this->ana);
        $this->freshRequest();
        $counts = fn () => collect(DB::select('SHOW TABLES'))
            ->mapWithKeys(fn ($row) => [array_values((array) $row)[0] => DB::table(array_values((array) $row)[0])->count()])
            ->all();
        $before = $counts();

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });
        $this->withToken($token)->getJson('/api/user/account-impact')->assertStatus(200);

        $this->assertSame([], array_values(array_filter($queries, fn ($sql) => str_contains($sql, 'for update'))));
        $this->assertSame([], array_values(array_filter($queries, fn ($sql) => preg_match('/^(insert|update|delete)/', $sql))));
        $this->assertSame($before, $counts());
    }

    public function test_another_members_groups_and_blockers_never_show_up(): void
    {
        $g = $this->group('Casa', [$this->ana->id, $this->bruno->id]);
        $this->blockingExpense($g, 'Mercado');
        $other = $this->group('Segredo', [$this->bruno->id]);

        $response = $this->impact($this->bruno)->assertStatus(200);

        $this->assertStringNotContainsString('Mercado', json_encode($response->json()));
        $this->assertSame(2, $response->json('groups_count'));
        $this->assertNotContains('Segredo', array_column($response->json('blocking'), 'group_name'));
        $this->assertNotNull($other);
    }

    public function test_a_deactivated_account_gets_401(): void
    {
        $token = auth('api')->login($this->ana);
        $this->ana->forceFill(['deactivated_at' => now()])->save();
        $this->freshRequest();

        $this->withToken($token)->getJson('/api/user/account-impact')->assertStatus(401);
    }

    public function test_it_shares_the_account_limiter_five_per_minute(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->impact($this->ana)->assertStatus(200);
        }

        $this->impact($this->ana)->assertStatus(429);
    }
}
