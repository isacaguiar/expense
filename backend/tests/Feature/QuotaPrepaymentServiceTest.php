<?php

namespace Tests\Feature;

use App\Exceptions\PrepaymentRefused;
use App\Models\GroupCycleSnapshot;
use App\Models\QuotaPrepayment;
use App\Models\SettlementConfirmation;
use App\Models\User;
use App\Services\QuotaPrepaymentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\Concerns\CapturesTransactionQueries;
use Tests\TestCase;

/**
 * TASK-691 (feature 20261129-adiantamento-de-parcela, plan §2): `QuotaPrepaymentService`, a elegibilidade, o
 * estado derivado, o envio, a decisão e a retirada.
 */
class QuotaPrepaymentServiceTest extends TestCase
{
    use BuildsPrepaymentScenarios;
    use CapturesTransactionQueries;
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

    private function service(): QuotaPrepaymentService
    {
        return app(QuotaPrepaymentService::class);
    }

    /** Um arquivo de comprovante no disco falso; devolve o caminho. */
    private function proof(int $groupId, string $name = 'a.jpg'): string
    {
        $path = "comprovantes/{$groupId}/{$name}";
        Storage::disk('local')->put($path, 'x');

        return $path;
    }

    private function assertHttp(int $status, callable $action): void
    {
        try {
            $action();
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());

            return;
        }

        $this->fail("esperava HTTP {$status}");
    }

    private function assertRefused(callable $action, ?string $contains = null): void
    {
        try {
            $action();
        } catch (PrepaymentRefused $e) {
            if ($contains !== null) {
                $this->assertStringContainsString($contains, $e->getMessage());
            }
            $this->assertTrue(true);

            return;
        }

        $this->fail('esperava PrepaymentRefused');
    }

    /** Envia o adiantamento do devedor e devolve a linha. */
    private function send($expense, User $debtor, int $group, int $cyclesAgo = 0, ?int $senderId = null, string $name = 'a.jpg')
    {
        return $this->service()->submit($expense, $debtor->id, $cyclesAgo, $senderId ?? $debtor->id, $this->proof($group, $name), null)['prepayment'];
    }

    // --- prepayableQuota: o que vale ---------------------------------------

    public function test_the_current_cycle_quota_is_prepayable_and_the_amount_is_the_rounded_share(): void
    {
        [, , $debtor, , $expense, $quota] = $this->prepaymentScenario();

        $this->assertTrue($this->service()->prepayableQuota($expense, $debtor->id, 0)->is($quota));
        $this->assertSame(50.0, $this->service()->amountFor($expense, $quota));
    }

    public function test_the_amount_is_rounded_to_two_places_with_three_participants(): void
    {
        [, , $debtor, $other, $expense, $quota] = $this->prepaymentScenario();
        $expense->payers()->attach($other->id);

        $this->assertSame(33.33, $this->service()->amountFor($expense, $quota));
        $this->assertSame(33.33, $this->service()->submit($expense, $debtor->id, 0, $debtor->id, $this->proof($expense->group_id), null)['prepayment']->amount);
    }

    public function test_a_future_cycle_quota_is_prepayable(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);

        $quota = $this->service()->prepayableQuota($expense, $debtor->id, -1);

        $this->assertSame(2, $quota->number);
    }

    // --- prepayableQuota: o que recusa -------------------------------------

    public function test_a_cycle_without_quota_is_refused(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario();

        $this->assertRefused(fn () => $this->service()->prepayableQuota($expense, $debtor->id, -1), 'Não há parcela');
    }

    public function test_an_unpaid_quota_is_refused(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10'], paid: false);

        $this->assertRefused(fn () => $this->service()->prepayableQuota($expense, $debtor->id, 0), 'ainda não foi paga');
    }

    public function test_a_born_paid_quota_is_refused(): void
    {
        [, , $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $quota->update(['born_paid' => true]);

        $this->assertRefused(fn () => $this->service()->prepayableQuota($expense, $debtor->id, 0), 'nasceu paga');
    }

    public function test_a_member_who_is_not_a_participant_is_refused(): void
    {
        [, , , $other, $expense] = $this->prepaymentScenario();

        $this->assertRefused(fn () => $this->service()->prepayableQuota($expense, $other->id, 0), 'participa');
    }

    public function test_the_creditor_cannot_prepay_his_own_share(): void
    {
        [, $creditor, , , $expense] = $this->prepaymentScenario();

        $this->assertRefused(fn () => $this->service()->prepayableQuota($expense, $creditor->id, 0), 'credor');
    }

    public function test_a_deleted_expense_is_refused(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario();
        $expense->update(['deleted' => true]);

        $this->assertRefused(fn () => $this->service()->prepayableQuota($expense->fresh(), $debtor->id, 0), 'excluída');
    }

    public function test_a_cycle_closed_by_date_is_refused(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(['2026-07-10']);

        $this->assertRefused(fn () => $this->service()->prepayableQuota($expense, $debtor->id, 1), 'fechada');
    }

    public function test_a_cycle_in_the_grace_window_still_counts_as_open(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(['2026-07-10']);
        Carbon::setTestNow('2026-08-03');

        $this->assertTrue($this->service()->prepayableQuota($expense, $debtor->id, 1)->exists);
    }

    public function test_a_cycle_closed_manually_is_refused(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario();
        $this->closeCycleManually($group, '2026-08-01', '2026-08-31');

        $this->assertRefused(fn () => $this->service()->prepayableQuota($expense, $debtor->id, 0), 'fechada');
    }

    public function test_a_sealed_cycle_is_refused(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario();
        $this->closeCycleManually($group, '2026-08-01', '2026-08-31')->update(['settled_at' => now()]);

        $this->assertRefused(fn () => $this->service()->prepayableQuota($expense, $debtor->id, 0), 'encerrada');
    }

    public function test_a_reopened_cycle_without_settlement_proof_is_prepayable_again(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario();
        $snapshot = $this->closeCycleManually($group, '2026-08-01', '2026-08-31');
        $snapshot->update(['reopened_at' => now()->addMinute()]);

        $this->assertTrue($this->service()->prepayableQuota($expense, $debtor->id, 0)->exists);
    }

    public function test_a_reopened_cycle_that_already_has_a_settlement_proof_is_refused(): void
    {
        [$group, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario();
        $snapshot = $this->closeCycleManually($group, '2026-08-01', '2026-08-31');
        $snapshot->update(['reopened_at' => now()->addMinute()]);
        // O acerto de OUTRO par do mesmo ciclo também conta (A3 do plan).
        SettlementConfirmation::create([
            'group_id' => $group->id, 'cycle_start' => '2026-08-01', 'cycle_end' => '2026-08-31',
            'from_user_id' => $other->id, 'to_user_id' => $creditor->id, 'amount' => 10,
            'proof_path' => 'comprovantes/'.$group->id.'/s.jpg', 'confirmed_at' => now(),
        ]);

        $this->assertRefused(fn () => $this->service()->prepayableQuota($expense, $debtor->id, 0), 'já tem comprovante');
    }

    // --- submit ------------------------------------------------------------

    public function test_submit_creates_the_pending_row_with_the_planned_fields(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $path = $this->proof($group->id);

        $result = $this->service()->submit($expense, $debtor->id, 0, $debtor->id, $path, 'pix feito');
        $row = $result['prepayment']->fresh();

        $this->assertFalse($result['resent']);
        $this->assertSame(QuotaPrepayment::STATUS_PENDING, $row->status());
        $this->assertSame($group->id, (int) $row->group_id);
        $this->assertSame($quota->id, (int) $row->quota_id);
        $this->assertSame($expense->id, (int) $row->expense_id);
        $this->assertSame($debtor->id, (int) $row->user_id);
        $this->assertSame($creditor->id, (int) $row->creditor_id);
        $this->assertSame($debtor->id, (int) $row->sent_by);
        $this->assertSame('2026-08-01', $row->cycle_start->toDateString());
        $this->assertSame(50.0, $row->amount);
        $this->assertSame($path, $row->proof_path);
        $this->assertSame('pix feito', $row->note);
        $this->assertSame('2026-08-19 00:00:00', $row->sent_at->toDateTimeString());
    }

    public function test_submit_of_a_future_quota_records_the_future_cycle(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);

        $row = $this->send($expense, $debtor, $group->id, -1);

        $this->assertSame('2026-09-01', $row->fresh()->cycle_start->toDateString());
        $this->assertSame(2, $row->quota->number);
    }

    public function test_a_member_without_the_link_cannot_send_for_someone_else(): void
    {
        [$group, , $debtor, $other, $expense] = $this->prepaymentScenario();

        $this->assertHttp(403, fn () => $this->service()->submit($expense, $debtor->id, 0, $other->id, $this->proof($group->id), null));
        $this->assertSame(0, QuotaPrepayment::count());
    }

    public function test_the_creditor_cannot_send_for_the_debtor_without_the_link(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();

        $this->assertHttp(403, fn () => $this->service()->submit($expense, $debtor->id, 0, $creditor->id, $this->proof($group->id), null));
    }

    public function test_the_responsible_can_send_for_the_debtor_and_is_recorded_as_sender(): void
    {
        [$group, , $debtor, $other, $expense] = $this->prepaymentScenario();
        $this->linkResponsible($group, $debtor, $other);

        $row = $this->send($expense, $debtor, $group->id, 0, $other->id);

        $this->assertSame($other->id, (int) $row->fresh()->sent_by);
        $this->assertSame($debtor->id, (int) $row->fresh()->user_id);
    }

    public function test_a_refused_eligibility_creates_no_row(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario(['2026-07-10']);

        $this->assertRefused(fn () => $this->send($expense, $debtor, $group->id, 1));
        $this->assertSame(0, QuotaPrepayment::count());
    }

    public function test_a_second_send_while_pending_is_refused(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($expense, $debtor, $group->id);

        $this->assertRefused(fn () => $this->send($expense, $debtor, $group->id, 0, null, 'b.jpg'), 'aguardando o credor');
        $this->assertSame(1, QuotaPrepayment::count());
    }

    public function test_an_accepted_one_cannot_be_sent_again(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($expense, $debtor, $group->id);
        $this->service()->accept($expense, $debtor->id, $creditor->id, 0);

        $this->assertRefused(fn () => $this->send($expense, $debtor, $group->id, 0, null, 'b.jpg'), 'já foi aceito');
    }

    public function test_resending_after_a_refusal_reuses_the_row_clears_the_refusal_and_replaces_the_file(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $first = $this->send($expense, $debtor, $group->id);
        $oldPath = $first->proof_path;
        $this->service()->refuse($expense, $debtor->id, $creditor->id, 0, 'borrado');

        $result = $this->service()->submit($expense, $debtor->id, 0, $debtor->id, $this->proof($group->id, 'novo.jpg'), 'de novo');
        $row = $result['prepayment']->fresh();

        $this->assertTrue($result['resent']);
        $this->assertSame($first->id, $row->id, 'a linha é reaproveitada');
        $this->assertSame(1, QuotaPrepayment::count());
        $this->assertSame(QuotaPrepayment::STATUS_PENDING, $row->status());
        $this->assertNull($row->refused_at);
        $this->assertNull($row->refusal_reason);
        $this->assertSame("comprovantes/{$group->id}/novo.jpg", $row->proof_path);
        Storage::disk('local')->assertExists("comprovantes/{$group->id}/novo.jpg");
        Storage::disk('local')->assertMissing($oldPath);
    }

    public function test_resending_after_a_withdrawal_reuses_the_row_without_the_resent_flag(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario();
        $first = $this->send($expense, $debtor, $group->id);
        $this->service()->withdraw($expense, $debtor->id, $debtor->id, 0);

        $result = $this->service()->submit($expense, $debtor->id, 0, $debtor->id, $this->proof($group->id, 'novo.jpg'), null);

        $this->assertFalse($result['resent']);
        $this->assertSame($first->id, $result['prepayment']->id);
        $this->assertNull($result['prepayment']->fresh()->withdrawn_at);
        $this->assertSame(QuotaPrepayment::STATUS_PENDING, $result['prepayment']->fresh()->status());
    }

    public function test_the_old_file_stays_while_the_new_one_is_not_recorded(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $first = $this->send($expense, $debtor, $group->id);
        $this->service()->refuse($expense, $debtor->id, $creditor->id, 0);

        // O reenvio falha na elegibilidade (ciclo fechado depois do envio): nada muda e o arquivo antigo fica.
        Carbon::setTestNow('2026-09-10');
        $this->assertRefused(fn () => $this->service()->submit($expense, $debtor->id, 1, $debtor->id, $this->proof($group->id, 'novo.jpg'), null));

        Storage::disk('local')->assertExists($first->proof_path);
        $this->assertSame($first->proof_path, $first->fresh()->proof_path);
    }

    // --- accept e refuse ---------------------------------------------------

    public function test_the_creditor_accepts_and_sent_at_is_not_listed_in_the_update(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $row = $this->send($expense, $debtor, $group->id);
        Carbon::setTestNow('2026-08-20 15:00:00');

        $queries = $this->queriesAfterTheTransactionOpens(fn () => $this->service()->accept($expense, $debtor->id, $creditor->id, 0));

        $updates = array_values(array_filter($queries, fn ($sql) => str_starts_with(strtolower($sql), 'update `ex_quota_prepayments`')));
        $this->assertCount(1, $updates);
        $this->assertStringContainsString('`accepted_at`', $updates[0]);
        $this->assertStringNotContainsString('`sent_at`', $updates[0]);

        $fresh = $row->fresh();
        $this->assertSame(QuotaPrepayment::STATUS_ACCEPTED, $fresh->status());
        $this->assertSame('2026-08-20 15:00:00', $fresh->accepted_at->toDateTimeString());
        $this->assertSame('2026-08-19 00:00:00', $fresh->sent_at->toDateTimeString());
    }

    public function test_the_returned_model_has_the_new_values_and_no_pending_attribute(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($expense, $debtor, $group->id);

        $accepted = $this->service()->accept($expense, $debtor->id, $creditor->id, 0);

        $this->assertSame(QuotaPrepayment::STATUS_ACCEPTED, $accepted->status());
        $this->assertFalse($accepted->isDirty());
    }

    public function test_only_the_creditor_decides(): void
    {
        [$group, , $debtor, $other, $expense] = $this->prepaymentScenario();
        $this->send($expense, $debtor, $group->id);

        $this->assertHttp(403, fn () => $this->service()->accept($expense, $debtor->id, $other->id, 0));
        $this->assertHttp(403, fn () => $this->service()->refuse($expense, $debtor->id, $debtor->id, 0));
        $this->assertSame(QuotaPrepayment::STATUS_PENDING, QuotaPrepayment::first()->status());
    }

    public function test_deciding_without_a_prepayment_is_a_404(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario();

        $this->assertHttp(404, fn () => $this->service()->accept($expense, $debtor->id, $creditor->id, 0));
        $this->assertHttp(404, fn () => $this->service()->refuse($expense, $debtor->id, $creditor->id, 0));
    }

    public function test_refusing_records_the_reason_and_keeps_the_file(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $row = $this->send($expense, $debtor, $group->id);

        $this->service()->refuse($expense, $debtor->id, $creditor->id, 0, 'Não recebi');

        $fresh = $row->fresh();
        $this->assertSame(QuotaPrepayment::STATUS_REFUSED, $fresh->status());
        $this->assertSame('Não recebi', $fresh->refusal_reason);
        $this->assertSame('2026-08-19 00:00:00', $fresh->sent_at->toDateTimeString());
        Storage::disk('local')->assertExists($fresh->proof_path);
    }

    public function test_a_decided_prepayment_cannot_be_decided_again(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);
        $this->send($expense, $debtor, $group->id);
        $this->service()->accept($expense, $debtor->id, $creditor->id, 0);
        $this->assertRefused(fn () => $this->service()->accept($expense, $debtor->id, $creditor->id, 0), 'já foi aceito');
        $this->assertRefused(fn () => $this->service()->refuse($expense, $debtor->id, $creditor->id, 0), 'já foi aceito');

        $this->send($expense, $debtor, $group->id, -1, null, 'f.jpg');
        $this->service()->refuse($expense, $debtor->id, $creditor->id, -1);
        $this->assertRefused(fn () => $this->service()->accept($expense, $debtor->id, $creditor->id, -1), 'recusado');
        $this->assertRefused(fn () => $this->service()->refuse($expense, $debtor->id, $creditor->id, -1), 'já foi recusado');
    }

    public function test_a_withdrawn_prepayment_cannot_be_decided(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($expense, $debtor, $group->id);
        $this->service()->withdraw($expense, $debtor->id, $debtor->id, 0);

        $this->assertRefused(fn () => $this->service()->accept($expense, $debtor->id, $creditor->id, 0), 'retirado');
    }

    public function test_a_decision_is_refused_once_the_cycle_closed(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($expense, $debtor, $group->id);

        Carbon::setTestNow('2026-09-10');

        $this->assertRefused(fn () => $this->service()->accept($expense, $debtor->id, $creditor->id, 1), 'fechada');
        $this->assertRefused(fn () => $this->service()->refuse($expense, $debtor->id, $creditor->id, 1), 'fechada');
        $this->assertSame(QuotaPrepayment::STATUS_PENDING, QuotaPrepayment::first()->status());
    }

    public function test_a_decision_is_refused_when_the_cycle_gets_a_settlement_proof(): void
    {
        [$group, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario();
        $this->send($expense, $debtor, $group->id);
        SettlementConfirmation::create([
            'group_id' => $group->id, 'cycle_start' => '2026-08-01', 'cycle_end' => '2026-08-31',
            'from_user_id' => $other->id, 'to_user_id' => $creditor->id, 'amount' => 10,
            'proof_path' => 'comprovantes/'.$group->id.'/s.jpg', 'confirmed_at' => now(),
        ]);

        $this->assertRefused(fn () => $this->service()->accept($expense, $debtor->id, $creditor->id, 0), 'já tem comprovante');
    }

    // --- withdraw ----------------------------------------------------------

    public function test_the_sender_withdraws_a_pending_prepayment_and_the_row_stays(): void
    {
        [$group, , $debtor, $other, $expense] = $this->prepaymentScenario();
        $this->linkResponsible($group, $debtor, $other);
        $row = $this->send($expense, $debtor, $group->id, 0, $other->id);

        $this->service()->withdraw($expense, $debtor->id, $other->id, 0);

        $fresh = $row->fresh();
        $this->assertNotNull($fresh, 'sem hard delete');
        $this->assertSame(QuotaPrepayment::STATUS_WITHDRAWN, $fresh->status());
        $this->assertSame('2026-08-19 00:00:00', $fresh->sent_at->toDateTimeString());
        Storage::disk('local')->assertMissing($row->proof_path);
    }

    public function test_the_debtor_withdraws_a_refused_prepayment(): void
    {
        [$group, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario();
        $this->linkResponsible($group, $debtor, $other);
        $this->send($expense, $debtor, $group->id, 0, $other->id);
        $this->service()->refuse($expense, $debtor->id, $creditor->id, 0);

        $this->service()->withdraw($expense, $debtor->id, $debtor->id, 0);

        $this->assertSame(QuotaPrepayment::STATUS_WITHDRAWN, QuotaPrepayment::first()->status());
    }

    public function test_the_creditor_and_strangers_cannot_withdraw(): void
    {
        [$group, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario();
        $this->send($expense, $debtor, $group->id);

        $this->assertHttp(403, fn () => $this->service()->withdraw($expense, $debtor->id, $creditor->id, 0));
        $this->assertHttp(403, fn () => $this->service()->withdraw($expense, $debtor->id, $other->id, 0));
        $this->assertSame(QuotaPrepayment::STATUS_PENDING, QuotaPrepayment::first()->status());
    }

    public function test_an_accepted_prepayment_is_never_withdrawn(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $row = $this->send($expense, $debtor, $group->id);
        $this->service()->accept($expense, $debtor->id, $creditor->id, 0);

        $this->assertRefused(fn () => $this->service()->withdraw($expense, $debtor->id, $debtor->id, 0), 'já foi aceito');
        Storage::disk('local')->assertExists($row->proof_path);
    }

    public function test_withdrawing_twice_is_refused_and_without_a_prepayment_is_a_404(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);
        $this->send($expense, $debtor, $group->id);
        $this->service()->withdraw($expense, $debtor->id, $debtor->id, 0);

        $this->assertRefused(fn () => $this->service()->withdraw($expense, $debtor->id, $debtor->id, 0), 'já foi retirado');
        $this->assertHttp(404, fn () => $this->service()->withdraw($expense, $debtor->id, $debtor->id, -1));
    }

    public function test_withdrawing_is_refused_once_the_cycle_closed(): void
    {
        [$group, , $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($expense, $debtor, $group->id);

        Carbon::setTestNow('2026-09-10');

        $this->assertRefused(fn () => $this->service()->withdraw($expense, $debtor->id, $debtor->id, 1), 'fechada');
    }

    public function test_the_withdrawn_file_stays_when_another_prepayment_uses_it(): void
    {
        [$group, , $debtor, $other, $expense] = $this->prepaymentScenario();
        $expense->payers()->attach($other->id);
        $shared = $this->proof($group->id, 'shared.jpg');
        $this->service()->submit($expense, $debtor->id, 0, $debtor->id, $shared, null);
        $this->service()->submit($expense, $other->id, 0, $other->id, $shared, null);

        $this->service()->withdraw($expense, $debtor->id, $debtor->id, 0);

        Storage::disk('local')->assertExists($shared);
    }

    // --- o estado `expired` ------------------------------------------------

    public function test_a_pending_prepayment_expires_when_the_cycle_closes_and_the_others_do_not(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);
        $pending = $this->send($expense, $debtor, $group->id);
        $future = $this->send($expense, $debtor, $group->id, -1, null, 'b.jpg');
        $this->service()->accept($expense, $debtor->id, $creditor->id, -1);
        $this->assertSame('pending', $this->service()->statusFor($pending->fresh(), $group));

        Carbon::setTestNow('2026-09-10');

        $this->assertSame('expired', $this->service()->statusFor($pending->fresh(), $group));
        $this->assertSame(QuotaPrepayment::STATUS_ACCEPTED, $this->service()->statusFor($future->fresh(), $group));
    }

    public function test_refused_and_withdrawn_do_not_expire(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $refused = $this->send($expense, $debtor, $group->id);
        $this->service()->refuse($expense, $debtor->id, $creditor->id, 0);
        Carbon::setTestNow('2026-09-10');

        $this->assertSame(QuotaPrepayment::STATUS_REFUSED, $this->service()->statusFor($refused->fresh(), $group));
        $this->assertSame(QuotaPrepayment::STATUS_WITHDRAWN, $this->service()->statusFor(
            QuotaPrepayment::factory()->withdrawn()->make(['cycle_start' => '2026-08-01']),
            $group
        ));
    }

    public function test_a_pending_prepayment_expires_on_manual_close_seal_and_settlement_proof(): void
    {
        [$group, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario();
        $row = $this->send($expense, $debtor, $group->id);
        $this->assertSame('pending', $this->service()->statusFor($row->fresh(), $group));

        $snapshot = $this->closeCycleManually($group, '2026-08-01', '2026-08-31');
        $this->assertSame('expired', $this->service()->statusFor($row->fresh(), $group));

        // Reaberto sem acerto pago: o pendente volta a valer (plan §2).
        $snapshot->update(['reopened_at' => now()->addMinute()]);
        $this->assertSame('pending', $this->service()->statusFor($row->fresh(), $group));

        SettlementConfirmation::create([
            'group_id' => $group->id, 'cycle_start' => '2026-08-01', 'cycle_end' => '2026-08-31',
            'from_user_id' => $other->id, 'to_user_id' => $creditor->id, 'amount' => 10,
            'proof_path' => 'comprovantes/'.$group->id.'/s.jpg', 'confirmed_at' => now(),
        ]);
        $this->assertSame('expired', $this->service()->statusFor($row->fresh(), $group));

        GroupCycleSnapshot::where('group_id', $group->id)->update(['settled_at' => now()]);
        $this->assertSame('expired', $this->service()->statusFor($row->fresh(), $group));
    }

    public function test_the_unique_row_per_quota_and_participant_holds_across_a_resend_cycle(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($expense, $debtor, $group->id);
        $this->service()->refuse($expense, $debtor->id, $creditor->id, 0);
        $this->send($expense, $debtor, $group->id, 0, null, 'b.jpg');
        $this->service()->withdraw($expense, $debtor->id, $debtor->id, 0);
        $this->send($expense, $debtor, $group->id, 0, null, 'c.jpg');

        $this->assertSame(1, DB::table('ex_quota_prepayments')->count());
    }
}
