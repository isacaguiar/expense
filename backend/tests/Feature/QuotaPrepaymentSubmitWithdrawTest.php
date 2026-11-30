<?php

namespace Tests\Feature;

use App\Exceptions\PrepaymentRefused;
use App\Models\Quota;
use App\Models\QuotaPrepayment;
use App\Models\User;
use App\Services\QuotaPrepaymentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/**
 * TASK-696 (feature 20261129-adiantamento-de-parcela, plan §5): `POST` e `DELETE /expenses/{id}/prepayment`.
 */
class QuotaPrepaymentSubmitWithdrawTest extends TestCase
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

    private function send(User $caller, $expenseId, array $fields = [], bool $withFile = true): TestResponse
    {
        if ($withFile) {
            $fields['comprovante'] = UploadedFile::fake()->image('comprovante.png');
        }

        return $this->withToken(auth('api')->login($caller))
            ->withHeader('Accept', 'application/json')
            ->post("/api/expenses/{$expenseId}/prepayment", $fields);
    }

    private function withdraw(User $caller, $expenseId, array $query = []): TestResponse
    {
        return $this->withToken(auth('api')->login($caller))
            ->deleteJson("/api/expenses/{$expenseId}/prepayment?".http_build_query($query));
    }

    private function files(): array
    {
        return Storage::disk('local')->allFiles();
    }

    public function test_the_debtor_sends_his_own_share(): void
    {
        [, , $debtor, , $expense, $quota] = $this->prepaymentScenario();

        $this->send($debtor, $expense->id, ['descricao' => 'Pix de manhã'])->assertCreated()
            ->assertJsonPath('prepayment.status', 'pending')
            ->assertJsonPath('prepayment.userId', $debtor->id);

        $row = QuotaPrepayment::where('quota_id', $quota->id)->firstOrFail();
        $this->assertSame($debtor->id, $row->user_id);
        $this->assertSame($debtor->id, $row->sent_by);
        $this->assertEquals(50, $row->amount);
        $this->assertSame('Pix de manhã', $row->note);
        $this->assertCount(1, $this->files());
        Storage::disk('local')->assertExists($row->proof_path);
    }

    public function test_the_proof_is_required(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario();

        $this->send($debtor, $expense->id, [], false)->assertStatus(422)->assertJsonValidationErrors('comprovante');
        $this->assertSame(0, QuotaPrepayment::count());
    }

    public function test_a_future_cycle_is_reached_by_a_negative_cycles_ago(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);

        $this->send($debtor, $expense->id, ['cycles_ago' => -1])->assertCreated();

        $row = QuotaPrepayment::firstOrFail();
        $this->assertSame(2, Quota::findOrFail($row->quota_id)->number);
    }

    public function test_a_responsible_sends_for_the_debtor(): void
    {
        [$group, , $debtor, $other, $expense] = $this->prepaymentScenario();
        $this->linkResponsible($group, $debtor, $other);

        $this->send($other, $expense->id, ['user_id' => $debtor->id])->assertCreated();

        $row = QuotaPrepayment::firstOrFail();
        $this->assertSame($debtor->id, $row->user_id);
        $this->assertSame($other->id, $row->sent_by);
    }

    public function test_someone_who_does_not_pay_for_the_debtor_gets_403_before_anything_else(): void
    {
        [, , $debtor, $other, $expense] = $this->prepaymentScenario();

        // `cycles_ago` 99 não tem parcela: um 422 de parcela aqui provaria que a consulta veio antes do 403.
        $this->send($other, $expense->id, ['user_id' => $debtor->id, 'cycles_ago' => 99])->assertForbidden();
        $this->assertSame([], $this->files());
        $this->assertSame(0, QuotaPrepayment::count());
    }

    public function test_the_order_is_404_then_validation_then_403(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario();
        $outsider = User::factory()->create();

        $this->send($outsider, $expense->id, ['cycles_ago' => 'x'])->assertNotFound();
        $this->send($debtor, 999999)->assertNotFound();
        $this->send($debtor, '5abc')->assertNotFound();
        $this->send($debtor, $expense->id, ['cycles_ago' => 'x'])->assertStatus(422)->assertJsonValidationErrors('cycles_ago');
        $this->send($debtor, $expense->id, ['user_id' => 999999])->assertStatus(422)->assertJsonValidationErrors('user_id');
    }

    public function test_a_deleted_expense_is_a_404(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario();
        $expense->update(['deleted' => true]);

        $this->send($debtor, $expense->id)->assertNotFound();
    }

    public function test_the_service_rules_are_refused_before_the_file_is_stored(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();

        $this->send($debtor, $expense->id, ['cycles_ago' => 1])->assertStatus(422); // ciclo fechado
        $this->send($creditor, $expense->id)->assertStatus(422); // o credor não adianta a própria parte
        $this->closeCycleManually($group, '2026-08-01', '2026-08-31');
        $this->send($debtor, $expense->id)->assertStatus(422); // ciclo encerrado

        $this->assertSame([], $this->files());
        $this->assertSame(0, QuotaPrepayment::count());
    }

    public function test_an_unpaid_installment_is_refused_without_a_file(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10'], false);

        $this->send($debtor, $expense->id)->assertStatus(422);
        $this->assertSame([], $this->files());
    }

    public function test_a_second_send_while_pending_is_refused_without_a_new_file(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($debtor, $expense->id)->assertCreated();

        $this->send($debtor, $expense->id)->assertStatus(422);
        $this->assertCount(1, $this->files());
    }

    public function test_the_pending_state_is_refused_before_the_service_writes_anything(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($debtor, $expense->id)->assertCreated();
        $this->partialMock(QuotaPrepaymentService::class)->shouldNotReceive('submit');

        $this->send($debtor, $expense->id)->assertStatus(422);
        $this->assertCount(1, $this->files());
    }

    public function test_the_file_is_stored_in_the_folder_of_the_expense_group(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario();

        $this->send($debtor, $expense->id)->assertCreated();

        $this->assertStringStartsWith("comprovantes/{$group->id}/", QuotaPrepayment::firstOrFail()->proof_path);
    }

    public function test_a_future_prepayment_is_withdrawn_by_its_negative_cycles_ago(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);
        $this->send($debtor, $expense->id, ['cycles_ago' => -1])->assertCreated();

        $this->withdraw($debtor, $expense->id)->assertNotFound();
        $this->withdraw($debtor, $expense->id, ['cycles_ago' => -1])->assertOk();
        $this->assertSame('withdrawn', QuotaPrepayment::firstOrFail()->status());
    }

    public function test_a_race_refusal_inside_the_service_deletes_the_new_file(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario();
        $mock = $this->partialMock(QuotaPrepaymentService::class);
        $mock->shouldReceive('assertSendable')->once();
        $mock->shouldReceive('submit')->once()->andThrow(new PrepaymentRefused('corrida'));

        $this->send($debtor, $expense->id)->assertStatus(422)->assertJsonPath('error', 'corrida');
        $this->assertSame([], $this->files());
    }

    public function test_an_unexpected_failure_inside_the_service_deletes_the_new_file(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario();
        $mock = $this->partialMock(QuotaPrepaymentService::class);
        $mock->shouldReceive('assertSendable')->once();
        $mock->shouldReceive('submit')->once()->andThrow(new \RuntimeException('banco caiu'));

        $this->send($debtor, $expense->id)->assertStatus(500);
        $this->assertSame([], $this->files());
    }

    public function test_send_withdraw_and_resend_end_to_end(): void
    {
        [, , $debtor, , $expense, $quota] = $this->prepaymentScenario();

        $this->send($debtor, $expense->id)->assertCreated();
        $firstPath = QuotaPrepayment::firstOrFail()->proof_path;

        $this->withdraw($debtor, $expense->id)->assertOk();
        $row = QuotaPrepayment::firstOrFail();
        $this->assertSame('withdrawn', $row->status());
        $this->assertSame([], $this->files(), 'o arquivo da retirada sai do disco');

        $this->send($debtor, $expense->id)->assertCreated()->assertJsonPath('prepayment.status', 'pending');
        $this->assertSame(1, QuotaPrepayment::where('quota_id', $quota->id)->count(), 'a mesma linha é reaproveitada');
        $this->assertNotSame($firstPath, QuotaPrepayment::firstOrFail()->proof_path);
        $this->assertCount(1, $this->files());
    }

    public function test_a_refused_prepayment_can_be_resent(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        QuotaPrepayment::factory()->refused('foto ruim')->create([
            'group_id' => $group->id, 'expense_id' => $expense->id, 'quota_id' => $quota->id,
            'user_id' => $debtor->id, 'creditor_id' => $creditor->id, 'cycle_start' => '2026-08-01',
        ]);

        $this->send($debtor, $expense->id)->assertCreated();
        $this->assertSame('pending', QuotaPrepayment::firstOrFail()->status());
    }

    public function test_the_sender_withdraws_what_a_responsible_sent_and_so_does_the_debtor(): void
    {
        [$group, , $debtor, $other, $expense] = $this->prepaymentScenario();
        $this->linkResponsible($group, $debtor, $other);

        $this->send($other, $expense->id, ['user_id' => $debtor->id])->assertCreated();
        $this->withdraw($other, $expense->id, ['user_id' => $debtor->id])->assertOk();

        $this->send($other, $expense->id, ['user_id' => $debtor->id])->assertCreated();
        $this->withdraw($debtor, $expense->id)->assertOk();
        $this->assertSame('withdrawn', QuotaPrepayment::firstOrFail()->status());
    }

    public function test_someone_else_cannot_withdraw(): void
    {
        [, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario();
        $this->send($debtor, $expense->id)->assertCreated();

        $this->withdraw($other, $expense->id, ['user_id' => $debtor->id])->assertForbidden();
        $this->withdraw($creditor, $expense->id, ['user_id' => $debtor->id])->assertForbidden();
        $this->assertSame('pending', QuotaPrepayment::firstOrFail()->status());
        $this->assertCount(1, $this->files());
    }

    public function test_an_accepted_prepayment_cannot_be_withdrawn(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        QuotaPrepayment::factory()->accepted()->create([
            'group_id' => $group->id, 'expense_id' => $expense->id, 'quota_id' => $quota->id,
            'user_id' => $debtor->id, 'creditor_id' => $creditor->id, 'sent_by' => $debtor->id, 'cycle_start' => '2026-08-01',
        ]);

        $this->withdraw($debtor, $expense->id)->assertStatus(422);
        $this->assertSame('accepted', QuotaPrepayment::firstOrFail()->status());
    }

    public function test_withdrawing_without_a_prepayment_is_a_404_and_a_non_member_cannot_see_the_expense(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario();
        $outsider = User::factory()->create();

        $this->withdraw($debtor, $expense->id)->assertNotFound();
        $this->withdraw($outsider, $expense->id)->assertNotFound();
        $this->withdraw($debtor, $expense->id, ['cycles_ago' => 'x'])->assertStatus(422);
    }
}
