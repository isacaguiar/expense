<?php

namespace Tests\Feature;

use App\Models\Quota;
use App\Models\QuotaPrepayment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/**
 * TASK-707 (feature 20261129-adiantamento-de-parcela, achados MÉDIO-1 e BAIXO-1 da TASK-701): a parcela é travada
 * (`FOR UPDATE`) antes do adiantamento em `unpay`, no envio e na decisão, e o estado é reconferido sob a trava;
 * quem enviou retira o comprovante mesmo depois de o pagamento da parcela ter sido desfeito.
 *
 * A "outra sessão" é simulada com `DB::beforeExecuting`: na primeira consulta `FOR UPDATE` de `ex_quotas`, antes de
 * ela rodar, o teste grava o que o outro pedido teria acabado de gravar. Sem a trava, essa consulta nunca existe e
 * a mudança nunca é injetada; sem a reconferência, ela é ignorada.
 */
class PrepaymentRaceLocksTest extends TestCase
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

    /** Roda `$inject` uma vez, antes da primeira consulta `FOR UPDATE` de `ex_quotas`. */
    private function onFirstQuotaLock(callable $inject): void
    {
        $fired = false;

        DB::beforeExecuting(function (string $sql) use (&$fired, $inject) {
            if ($fired || ! str_contains($sql, 'for update') || ! str_contains($sql, 'ex_quotas')) {
                return;
            }

            $fired = true;
            $inject();
        });
    }

    private function send(User $caller, $expenseId): TestResponse
    {
        return $this->withToken(auth('api')->login($caller))->withHeader('Accept', 'application/json')
            ->post("/api/expenses/{$expenseId}/prepayment", ['comprovante' => UploadedFile::fake()->image('p.png')]);
    }

    private function row($group, $creditor, $debtor, $expense, Quota $quota, string $state = 'pending'): QuotaPrepayment
    {
        $factory = QuotaPrepayment::factory();
        if ($state !== 'pending') {
            $factory = $factory->{$state}();
        }

        $row = $factory->create([
            'group_id' => $group->id, 'expense_id' => $expense->id, 'quota_id' => $quota->id,
            'user_id' => $debtor->id, 'creditor_id' => $creditor->id, 'sent_by' => $debtor->id,
            'cycle_start' => '2026-08-01', 'proof_path' => "comprovantes/{$group->id}/".uniqid().'.png',
        ]);
        Storage::disk('local')->put($row->proof_path, 'IMG');

        return $row;
    }

    public function test_unpay_refuses_when_a_prepayment_lands_between_the_read_and_the_lock(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->onFirstQuotaLock(fn () => $this->row($group, $creditor, $debtor, $expense, $quota));

        $this->withToken(auth('api')->login($creditor))
            ->postJson("/api/expenses/{$expense->id}/unpay", ['cycles_ago' => 0])
            ->assertStatus(422)
            ->assertJsonPath('error', 'Esta parcela tem adiantamento e não pode ser alterada.');

        $this->assertTrue($quota->fresh()->paid, 'a parcela segue paga');
    }

    public function test_unpay_refuses_when_the_installment_was_already_unpaid_under_the_lock(): void
    {
        [, $creditor, , , $expense, $quota] = $this->prepaymentScenario();
        $this->onFirstQuotaLock(fn () => DB::table('ex_quotas')->where('id', $quota->id)->update(['paid' => false]));

        $this->withToken(auth('api')->login($creditor))
            ->postJson("/api/expenses/{$expense->id}/unpay", ['cycles_ago' => 0])
            ->assertStatus(422)
            ->assertJsonPath('error', 'Esta despesa não está paga nessa competência.');
    }

    public function test_the_send_refuses_when_the_installment_was_unpaid_between_the_read_and_the_lock(): void
    {
        [, , $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->onFirstQuotaLock(fn () => DB::table('ex_quotas')->where('id', $quota->id)->update(['paid' => false]));

        $this->send($debtor, $expense->id)->assertStatus(422)
            ->assertJsonPath('error', 'A parcela ainda não foi paga pelo credor.');

        $this->assertSame(0, QuotaPrepayment::count());
        $this->assertSame([], Storage::disk('local')->allFiles(), 'o arquivo novo foi apagado');
    }

    public function test_the_send_refuses_when_the_installment_became_born_paid_under_the_lock(): void
    {
        [, , $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->onFirstQuotaLock(fn () => DB::table('ex_quotas')->where('id', $quota->id)->update(['born_paid' => true]));

        $this->send($debtor, $expense->id)->assertStatus(422);
        $this->assertSame(0, QuotaPrepayment::count());
    }

    public function test_the_decision_refuses_when_the_installment_was_unpaid_under_the_lock(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->row($group, $creditor, $debtor, $expense, $quota);
        $this->onFirstQuotaLock(fn () => DB::table('ex_quotas')->where('id', $quota->id)->update(['paid' => false]));

        $this->withToken(auth('api')->login($creditor))
            ->postJson("/api/expenses/{$expense->id}/prepayment/accept", ['user_id' => $debtor->id])
            ->assertStatus(422);

        $this->assertSame('pending', QuotaPrepayment::firstOrFail()->status());
    }

    public function test_the_three_paths_do_take_the_quota_lock(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $locks = 0;
        DB::listen(function ($query) use (&$locks) {
            if (str_contains($query->sql, 'for update') && str_contains($query->sql, 'ex_quotas')) {
                $locks++;
            }
        });

        $this->send($debtor, $expense->id)->assertCreated();
        $afterSend = $locks;
        $this->withToken(auth('api')->login($creditor))->postJson("/api/expenses/{$expense->id}/prepayment/refuse", ['user_id' => $debtor->id])->assertOk();
        $afterRefuse = $locks;
        $this->withToken(auth('api')->login($creditor))->postJson("/api/expenses/{$expense->id}/unpay", ['cycles_ago' => 0])->assertOk();

        $this->assertGreaterThan(0, $afterSend, 'o envio trava a parcela');
        $this->assertGreaterThan($afterSend, $afterRefuse, 'a decisão trava a parcela');
        $this->assertGreaterThan($afterRefuse, $locks, 'o unpay trava a parcela');
        $this->assertFalse($quota->fresh()->paid);
    }

    public function test_the_sender_withdraws_a_refused_prepayment_after_the_installment_was_unpaid(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $row = $this->row($group, $creditor, $debtor, $expense, $quota, 'refused');
        $this->withToken(auth('api')->login($creditor))->postJson("/api/expenses/{$expense->id}/unpay", ['cycles_ago' => 0])->assertOk();
        $this->assertFalse($quota->fresh()->paid);

        $this->withToken(auth('api')->login($debtor))
            ->deleteJson("/api/expenses/{$expense->id}/prepayment")
            ->assertOk();

        $this->assertSame('withdrawn', $row->fresh()->status());
        Storage::disk('local')->assertMissing($row->proof_path);
    }

    public function test_the_withdrawal_still_needs_a_cycle_that_accepts_decisions(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->row($group, $creditor, $debtor, $expense, $quota, 'refused');
        $quota->update(['paid' => false]);
        $this->closeCycleManually($group, '2026-08-01', '2026-08-31');

        $this->withToken(auth('api')->login($debtor))
            ->deleteJson("/api/expenses/{$expense->id}/prepayment")
            ->assertStatus(422);
    }

    public function test_the_withdrawal_still_answers_403_to_who_is_not_a_party_and_404_without_a_prepayment(): void
    {
        [$group, $creditor, $debtor, $other, $expense, $quota] = $this->prepaymentScenario();
        $this->withToken(auth('api')->login($debtor))->deleteJson("/api/expenses/{$expense->id}/prepayment")->assertNotFound();

        $this->row($group, $creditor, $debtor, $expense, $quota, 'refused');
        $quota->update(['paid' => false]);

        $this->withToken(auth('api')->login($other))
            ->deleteJson("/api/expenses/{$expense->id}/prepayment?user_id={$debtor->id}")
            ->assertForbidden();
    }

    public function test_accepting_or_refusing_still_needs_the_installment_paid(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->row($group, $creditor, $debtor, $expense, $quota);
        $quota->update(['paid' => false]);
        $token = auth('api')->login($creditor);

        $this->withToken($token)->postJson("/api/expenses/{$expense->id}/prepayment/accept", ['user_id' => $debtor->id])->assertStatus(422);
        $this->withToken($token)->postJson("/api/expenses/{$expense->id}/prepayment/refuse", ['user_id' => $debtor->id])->assertStatus(422);
        $this->assertSame('pending', QuotaPrepayment::firstOrFail()->status());
    }
}
