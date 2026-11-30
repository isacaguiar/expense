<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\QuotaPrepayment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/**
 * TASK-699 (feature 20261129-adiantamento-de-parcela, plan §6): os avisos de sino do adiantamento, `prepayment_submitted`
 * (ao credor, uma vez por 24 h por parcela e devedor) e `prepayment_decided` (a quem enviou e ao devedor).
 */
class PrepaymentNoticesTest extends TestCase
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
        Notification::flushEventListeners();
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function send(User $caller, $expenseId, array $fields = []): TestResponse
    {
        return $this->withToken(auth('api')->login($caller))->withHeader('Accept', 'application/json')
            ->post("/api/expenses/{$expenseId}/prepayment", $fields + ['comprovante' => UploadedFile::fake()->image('p.png'), 'descricao' => 'segredo da nota']);
    }

    private function withdraw(User $caller, $expenseId, array $query = []): TestResponse
    {
        return $this->withToken(auth('api')->login($caller))->deleteJson("/api/expenses/{$expenseId}/prepayment?".http_build_query($query));
    }

    private function decide(User $caller, string $what, $expenseId, array $fields): TestResponse
    {
        return $this->withToken(auth('api')->login($caller))->postJson("/api/expenses/{$expenseId}/prepayment/{$what}", $fields);
    }

    private function submitted()
    {
        return Notification::where('type', 'prepayment_submitted');
    }

    private function decided()
    {
        return Notification::where('type', 'prepayment_decided');
    }

    public function test_the_creditor_is_told_when_the_debtor_sends(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();

        $this->send($debtor, $expense->id)->assertCreated();

        $rows = $this->submitted()->get();
        $this->assertCount(1, $rows);
        $this->assertSame($creditor->id, $rows[0]->user_id);
        $this->assertSame($group->id, $rows[0]->group_id);
        $this->assertEquals([
            'actorName' => $debtor->name, 'debtorName' => $debtor->name, 'groupId' => $group->id, 'groupName' => 'Casa',
            'amount' => '50.00', 'cycleLabel' => 'agosto/2026',
        ], $rows[0]->data);
        $this->assertSame(0, Notification::where('user_id', $debtor->id)->count(), 'quem enviou não é avisado');
    }

    public function test_a_responsible_sending_is_named_as_the_actor_and_the_debtor_as_the_owner(): void
    {
        [$group, , $debtor, $other, $expense] = $this->prepaymentScenario();
        $this->linkResponsible($group, $debtor, $other);

        $this->send($other, $expense->id, ['user_id' => $debtor->id])->assertCreated();

        $data = $this->submitted()->firstOrFail()->data;
        $this->assertSame($other->name, $data['actorName']);
        $this->assertSame($debtor->name, $data['debtorName']);
    }

    public function test_the_creditor_is_not_told_when_he_sent_it_himself(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->linkResponsible($group, $debtor, $creditor);

        $this->send($creditor, $expense->id, ['user_id' => $debtor->id])->assertCreated();

        $this->assertSame(0, $this->submitted()->count());
    }

    public function test_the_note_and_the_file_never_reach_the_notice(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario();

        $this->send($debtor, $expense->id)->assertCreated();

        $json = json_encode($this->submitted()->firstOrFail()->data);
        $this->assertStringNotContainsString('segredo', $json);
        $this->assertStringNotContainsString('comprovantes/', $json);
    }

    public function test_a_second_send_inside_24_hours_does_not_tell_the_creditor_again(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario();

        $this->send($debtor, $expense->id)->assertCreated();
        $this->withdraw($debtor, $expense->id)->assertOk();
        $this->send($debtor, $expense->id)->assertCreated();

        $this->assertSame(1, $this->submitted()->count());
    }

    public function test_the_window_is_still_closed_after_23_hours(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($debtor, $expense->id)->assertCreated();
        $this->withdraw($debtor, $expense->id)->assertOk();

        Carbon::setTestNow(Carbon::now()->addHours(23));
        $this->send($debtor, $expense->id)->assertCreated();

        $this->assertSame(1, $this->submitted()->count());
    }

    public function test_after_24_hours_the_creditor_is_told_again(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($debtor, $expense->id)->assertCreated();
        $this->withdraw($debtor, $expense->id)->assertOk();

        Carbon::setTestNow(Carbon::now()->addHours(25));
        $this->send($debtor, $expense->id)->assertCreated();

        $this->assertSame(2, $this->submitted()->count());
    }

    public function test_a_resend_after_a_refusal_restarts_the_window(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($debtor, $expense->id)->assertCreated();
        $this->decide($creditor, 'refuse', $expense->id, ['user_id' => $debtor->id])->assertOk();

        $this->send($debtor, $expense->id)->assertCreated();

        $this->assertSame(2, $this->submitted()->count(), 'o reenvio após recusa avisa de novo, dentro das 24 h');
    }

    public function test_the_window_is_per_installment_and_per_debtor(): void
    {
        [$group, , $debtor, $other, $expense] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);
        $expense->payers()->attach($other->id);

        $this->send($debtor, $expense->id)->assertCreated();
        $this->send($debtor, $expense->id, ['cycles_ago' => -1])->assertCreated();
        $this->linkResponsible($group, $other, $debtor);
        $this->send($debtor, $expense->id, ['user_id' => $other->id])->assertCreated();

        $this->assertSame(3, $this->submitted()->count());
    }

    public function test_a_refused_send_tells_nobody(): void
    {
        [, , $debtor, $other, $expense] = $this->prepaymentScenario();

        $this->send($other, $expense->id, ['user_id' => $debtor->id])->assertForbidden();
        $this->send($debtor, $expense->id, ['cycles_ago' => 99])->assertStatus(422);

        $this->assertSame(0, Notification::count());
    }

    public function test_accepting_tells_who_sent_and_the_debtor_but_not_the_creditor(): void
    {
        [$group, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario();
        $this->linkResponsible($group, $debtor, $other);
        $this->send($other, $expense->id, ['user_id' => $debtor->id])->assertCreated();

        $this->decide($creditor, 'accept', $expense->id, ['user_id' => $debtor->id])->assertOk();

        $rows = $this->decided()->get();
        $this->assertEqualsCanonicalizing([$other->id, $debtor->id], $rows->pluck('user_id')->all());
        $this->assertEquals([
            'actorName' => $creditor->name, 'debtorName' => $debtor->name, 'groupId' => $group->id, 'groupName' => 'Casa',
            'amount' => '50.00', 'cycleLabel' => 'agosto/2026', 'decision' => 'accepted',
        ], $rows[0]->data);
        $this->assertSame(0, $this->decided()->where('user_id', $creditor->id)->count());
    }

    public function test_when_the_debtor_sent_he_is_told_once(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($debtor, $expense->id)->assertCreated();

        $this->decide($creditor, 'accept', $expense->id, ['user_id' => $debtor->id])->assertOk();

        $this->assertSame([$debtor->id], $this->decided()->pluck('user_id')->all());
    }

    public function test_refusing_says_refused_and_leaves_the_reason_out(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($debtor, $expense->id)->assertCreated();

        $this->decide($creditor, 'refuse', $expense->id, ['user_id' => $debtor->id, 'reason' => 'motivo reservado'])->assertOk();

        $data = $this->decided()->firstOrFail()->data;
        $this->assertSame('refused', $data['decision']);
        $this->assertStringNotContainsString('motivo reservado', json_encode($data));
    }

    public function test_when_the_creditor_sent_it_himself_only_the_debtor_hears_of_the_decision(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->linkResponsible($group, $debtor, $creditor);
        $this->send($creditor, $expense->id, ['user_id' => $debtor->id])->assertCreated();

        $this->decide($creditor, 'accept', $expense->id, ['user_id' => $debtor->id])->assertOk();

        $this->assertSame([$debtor->id], $this->decided()->pluck('user_id')->all());
    }

    public function test_a_refused_decision_tells_nobody(): void
    {
        [, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario();
        $this->send($debtor, $expense->id)->assertCreated();
        $before = Notification::count();

        $this->decide($other, 'accept', $expense->id, ['user_id' => $debtor->id])->assertForbidden();
        $this->decide($creditor, 'accept', $expense->id, ['user_id' => $debtor->id, 'cycles_ago' => 99])->assertStatus(404);

        $this->assertSame($before, Notification::count());
        $this->assertSame('pending', QuotaPrepayment::firstOrFail()->status());
    }

    public function test_a_notifier_failure_on_send_is_logged_without_sql_and_the_send_still_succeeds(): void
    {
        Log::spy();
        [, , $debtor, , $expense] = $this->prepaymentScenario();
        $this->withToken(auth('api')->login($debtor));
        Notification::creating(function () {
            throw new RuntimeException('falha simulada ao gravar a notificação');
        });

        $this->send($debtor, $expense->id)->assertCreated();

        $this->assertSame(1, QuotaPrepayment::count(), 'o adiantamento ficou gravado');
        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message, $context = []) => ($context['type'] ?? null) === 'prepayment_submitted'
                && array_keys($context) === ['type', 'exception'])
            ->once();
    }

    public function test_a_notifier_failure_on_a_decision_is_logged_and_the_decision_still_succeeds(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->send($debtor, $expense->id)->assertCreated();
        Log::spy();
        Notification::creating(function () {
            throw new RuntimeException('falha simulada ao gravar a notificação');
        });

        $this->decide($creditor, 'accept', $expense->id, ['user_id' => $debtor->id])->assertOk();

        $this->assertSame('accepted', QuotaPrepayment::firstOrFail()->status());
        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message, $context = []) => ($context['type'] ?? null) === 'prepayment_decided')
            ->once();
    }
}
