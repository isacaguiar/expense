<?php

namespace Tests\Feature;

use App\Models\QuotaPrepayment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/**
 * TASK-697 (feature 20261129-adiantamento-de-parcela, plan §5): `POST /expenses/{id}/prepayment/accept` e
 * `/refuse`, só pelo credor.
 */
class QuotaPrepaymentDecisionTest extends TestCase
{
    use BuildsPrepaymentScenarios;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function hit(User $caller, string $verb, $expenseId, string $suffix, array $fields): TestResponse
    {
        return $this->withToken(auth('api')->login($caller))->withHeader('Accept', 'application/json')
            ->{$verb}("/api/expenses/{$expenseId}/prepayment{$suffix}", $fields);
    }

    private function send(User $caller, $expenseId, array $fields = []): TestResponse
    {
        return $this->hit($caller, 'post', $expenseId, '', $fields + ['comprovante' => UploadedFile::fake()->image('p.png')]);
    }

    private function accept(User $caller, $expenseId, array $fields): TestResponse
    {
        return $this->hit($caller, 'postJson', $expenseId, '/accept', $fields);
    }

    private function refuse(User $caller, $expenseId, array $fields): TestResponse
    {
        return $this->hit($caller, 'postJson', $expenseId, '/refuse', $fields);
    }

    /** O valor do acerto do devedor para o credor no ciclo aberto, ou nulo se o par não existe. */
    private function settlementAmount(User $viewer, $group, User $debtor): ?float
    {
        $settlements = $this->withToken(auth('api')->login($viewer))
            ->getJson("/api/groups/{$group->id}/expenses/summary?cycles_ago=0")
            ->assertOk()->json('settlements');

        $row = collect($settlements)->firstWhere('from_user_id', $debtor->id);

        return $row === null ? null : (float) $row['amount'];
    }

    public function test_the_creditor_accepts_and_the_settlement_drops(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $group->members()->detach();
        $group->members()->attach([$creditor->id, $debtor->id]);
        $this->send($debtor, $expense->id)->assertCreated();
        $this->assertSame(50.0, $this->settlementAmount($creditor, $group, $debtor), 'pendente não muda o acerto');

        $this->accept($creditor, $expense->id, ['user_id' => $debtor->id])->assertOk()
            ->assertJsonPath('status', 'accepted');

        $this->assertNull($this->settlementAmount($creditor, $group, $debtor), 'o par quitado sai do acerto');
        $this->assertNotNull(QuotaPrepayment::firstOrFail()->accepted_at);
    }

    public function test_the_creditor_refuses_with_a_reason_and_the_file_stays(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($debtor, $expense->id)->assertCreated();
        $path = QuotaPrepayment::firstOrFail()->proof_path;

        $this->refuse($creditor, $expense->id, ['user_id' => $debtor->id, 'reason' => 'Foto cortada'])->assertOk()
            ->assertJsonPath('status', 'refused');

        $row = QuotaPrepayment::firstOrFail();
        $this->assertSame('Foto cortada', $row->refusal_reason);
        $this->assertSame($path, $row->proof_path);
        Storage::disk('local')->assertExists($path);
    }

    public function test_the_reason_is_optional_and_capped_at_500(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($debtor, $expense->id)->assertCreated();

        $this->refuse($creditor, $expense->id, ['user_id' => $debtor->id, 'reason' => str_repeat('a', 501)])
            ->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->refuse($creditor, $expense->id, ['user_id' => $debtor->id])->assertOk();
        $this->assertNull(QuotaPrepayment::firstOrFail()->refusal_reason);
    }

    public function test_only_the_creditor_decides_and_the_403_comes_before_any_lookup(): void
    {
        [, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario();
        $this->send($debtor, $expense->id)->assertCreated();

        foreach ([$debtor, $other] as $caller) {
            // `cycles_ago` 99 não tem parcela nem adiantamento: um 404/422 provaria consulta antes do 403.
            $this->accept($caller, $expense->id, ['user_id' => $debtor->id, 'cycles_ago' => 99])->assertForbidden();
            $this->refuse($caller, $expense->id, ['user_id' => $debtor->id, 'cycles_ago' => 99])->assertForbidden();
        }
        $this->assertSame('pending', QuotaPrepayment::firstOrFail()->status());
        $this->assertNotNull($creditor);
    }

    public function test_the_order_is_404_then_validation_then_403(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $outsider = User::factory()->create();

        $this->accept($outsider, $expense->id, [])->assertNotFound();
        $this->accept($creditor, 999999, ['user_id' => $debtor->id])->assertNotFound();
        $this->accept($creditor, $expense->id, [])->assertStatus(422)->assertJsonValidationErrors('user_id');
        $this->accept($creditor, $expense->id, ['user_id' => $debtor->id, 'cycles_ago' => 'x'])->assertStatus(422);
        $this->accept($debtor, $expense->id, ['cycles_ago' => 'x'])->assertStatus(422);
    }

    public function test_without_a_prepayment_it_is_a_404(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario();

        $this->accept($creditor, $expense->id, ['user_id' => $debtor->id])->assertNotFound();
        $this->refuse($creditor, $expense->id, ['user_id' => $debtor->id])->assertNotFound();
    }

    public function test_an_already_decided_prepayment_is_a_422(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($debtor, $expense->id)->assertCreated();
        $this->accept($creditor, $expense->id, ['user_id' => $debtor->id])->assertOk();

        $this->accept($creditor, $expense->id, ['user_id' => $debtor->id])->assertStatus(422);
        $this->refuse($creditor, $expense->id, ['user_id' => $debtor->id])->assertStatus(422);
        $this->assertSame('accepted', QuotaPrepayment::firstOrFail()->status());
    }

    public function test_a_cycle_that_stopped_deciding_is_a_422_and_nothing_changes(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($debtor, $expense->id)->assertCreated();
        $this->closeCycleManually($group, '2026-08-01', '2026-08-31');

        $this->accept($creditor, $expense->id, ['user_id' => $debtor->id])->assertStatus(422);
        $this->refuse($creditor, $expense->id, ['user_id' => $debtor->id])->assertStatus(422);
        $this->assertSame('pending', QuotaPrepayment::firstOrFail()->status());
    }

    public function test_a_future_prepayment_is_decided_by_a_negative_cycles_ago(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);
        $this->send($debtor, $expense->id, ['cycles_ago' => -1])->assertCreated();

        $this->accept($creditor, $expense->id, ['user_id' => $debtor->id])->assertNotFound();
        $this->accept($creditor, $expense->id, ['user_id' => $debtor->id, 'cycles_ago' => -1])->assertOk();
    }

    public function test_a_future_prepayment_is_refused_by_a_negative_cycles_ago(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);
        $this->send($debtor, $expense->id, ['cycles_ago' => -1])->assertCreated();

        $this->refuse($creditor, $expense->id, ['user_id' => $debtor->id])->assertNotFound();
        $this->refuse($creditor, $expense->id, ['user_id' => $debtor->id, 'cycles_ago' => -1])->assertOk();
    }

    public function test_send_refuse_resend_and_accept_chain(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $group->members()->detach();
        $group->members()->attach([$creditor->id, $debtor->id]);

        $this->send($debtor, $expense->id)->assertCreated();
        $this->refuse($creditor, $expense->id, ['user_id' => $debtor->id, 'reason' => 'ilegível'])->assertOk();
        $this->assertSame(50.0, $this->settlementAmount($creditor, $group, $debtor), 'recusado não desconta');

        $this->send($debtor, $expense->id)->assertCreated();
        $row = QuotaPrepayment::firstOrFail();
        $this->assertSame('pending', $row->status());
        $this->assertNull($row->refusal_reason, 'o reenvio limpa o motivo anterior');

        $this->accept($creditor, $expense->id, ['user_id' => $debtor->id])->assertOk();
        $this->assertNull($this->settlementAmount($creditor, $group, $debtor));
    }
}
