<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * BL-125: `payers.*` e `user_payer_id` eram validados só com `exists`, que confere os ids de dentro de
 * um array e passa. O `syncWithoutDetaching` gravava o array como chave do pivô e o MySQL falhava
 * (`Unknown column '0'`): 500 com SQL no log, em vez de 422. Entrada malformada é 422, nunca 500.
 */
class ExpenseControllerStoreMalformedInputTest extends TestCase
{
    use DatabaseTransactions;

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

    /** @return array{0: User, 1: Group} */
    private function memberAndGroup(): array
    {
        $member = User::factory()->create();
        $group = Group::create(['name' => 'Grupo de teste']);
        $group->members()->attach($member->id);

        return [$member, $group];
    }

    private function payload(Group $group, User $member, array $overrides = []): array
    {
        return array_merge([
            'date_payment' => '2026-08-15',
            'description' => 'Despesa de teste',
            'expense_type' => 'IN_CASH',
            'installments' => 1,
            'total_value' => 100,
            'group_id' => $group->id,
            'user_creator_id' => $member->id,
            'user_payer_id' => $member->id,
            'payers' => [$member->id],
        ], $overrides);
    }

    private function storeAs(User $member, array $payload)
    {
        return $this->withToken(auth('api')->login($member))->postJson('/api/expenses', $payload);
    }

    public function test_a_payer_given_as_an_array_is_a_422_not_a_server_error(): void
    {
        [$member, $group] = $this->memberAndGroup();

        $response = $this->storeAs($member, $this->payload($group, $member, ['payers' => [[$member->id]]]));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('payers.0');
        $this->assertDatabaseMissing('ex_expenses', ['group_id' => $group->id]);
    }

    public function test_a_non_numeric_payer_is_a_422(): void
    {
        [$member, $group] = $this->memberAndGroup();

        $response = $this->storeAs($member, $this->payload($group, $member, ['payers' => ['abc']]));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('payers.0');
        $this->assertDatabaseMissing('ex_expenses', ['group_id' => $group->id]);
    }

    public function test_a_creditor_given_as_an_array_is_a_422_not_a_server_error(): void
    {
        [$member, $group] = $this->memberAndGroup();

        $response = $this->storeAs($member, $this->payload($group, $member, ['user_payer_id' => [$member->id]]));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('user_payer_id');
        $this->assertDatabaseMissing('ex_expenses', ['group_id' => $group->id]);
    }

    public function test_a_well_formed_payload_is_still_created(): void
    {
        [$member, $group] = $this->memberAndGroup();

        $response = $this->storeAs($member, $this->payload($group, $member));

        $response->assertStatus(201);
        $this->assertDatabaseHas('ex_expenses', ['group_id' => $group->id, 'description' => 'Despesa de teste']);
    }
}
