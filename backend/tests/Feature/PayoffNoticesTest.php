<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\QuotaPrepayment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/** TASK-974 (plan §5): avisos `payoff_submitted` e `payoff_decided`. "Agora" é 19/08/2026. */
class PayoffNoticesTest extends TestCase
{
    use BuildsPrepaymentScenarios;
    use DatabaseTransactions;

    private const FOUR = ['2026-07-10', '2026-08-10', '2026-09-10', '2026-10-10'];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Cache::flush();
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
            ->post("/api/expenses/{$expenseId}/payoff", $fields + ['comprovante' => UploadedFile::fake()->image('p.png'), 'descricao' => 'segredo da nota']);
    }

    private function withdraw(User $caller, $expenseId, int $debtorId): TestResponse
    {
        return $this->withToken(auth('api')->login($caller))->deleteJson("/api/expenses/{$expenseId}/payoff?user_id={$debtorId}");
    }

    private function decide(User $caller, string $what, $expenseId, array $fields): TestResponse
    {
        return $this->withToken(auth('api')->login($caller))->postJson("/api/expenses/{$expenseId}/payoff/{$what}", $fields);
    }

    private function submitted()
    {
        return Notification::where('type', 'payoff_submitted');
    }

    private function decided()
    {
        return Notification::where('type', 'payoff_decided');
    }

    public function test_one_notice_per_batch_goes_to_the_creditor(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);

        $this->send($debtor, $expense->id)->assertCreated();

        $rows = $this->submitted()->get();
        $this->assertCount(1, $rows);
        $this->assertSame($creditor->id, $rows[0]->user_id);
        $this->assertSame($group->id, $rows[0]->group_id);
        $this->assertEquals([
            'actorName' => $debtor->name, 'debtorName' => $debtor->name, 'groupId' => $group->id, 'groupName' => 'Casa',
            'amount' => '150.00', 'count' => 3,
        ], $rows[0]->data);
        $this->assertStringNotContainsString('segredo', json_encode($rows[0]->data));
    }

    public function test_a_responsible_sending_is_the_actor(): void
    {
        [$group, , $debtor, $other, $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->linkResponsible($group, $debtor, $other);

        $this->send($other, $expense->id, ['user_id' => $debtor->id])->assertCreated();

        $data = $this->submitted()->firstOrFail()->data;
        $this->assertSame($other->name, $data['actorName']);
        $this->assertSame($debtor->name, $data['debtorName']);
    }

    public function test_a_second_send_inside_24_hours_does_not_tell_again_but_after_24_hours_it_does(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);

        $this->send($debtor, $expense->id)->assertCreated();
        $this->withdraw($debtor, $expense->id, $debtor->id)->assertOk();
        $this->send($debtor, $expense->id)->assertCreated();
        $this->assertSame(1, $this->submitted()->count());

        Carbon::setTestNow('2026-08-20 12:00:00');
        $this->withdraw($debtor, $expense->id, $debtor->id)->assertOk();
        $this->send($debtor, $expense->id)->assertCreated();
        $this->assertSame(2, $this->submitted()->count());
    }

    public function test_a_resend_after_a_refusal_restarts_the_window(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->send($debtor, $expense->id)->assertCreated();
        $this->decide($creditor, 'refuse', $expense->id, ['user_id' => $debtor->id])->assertOk();

        $this->send($debtor, $expense->id)->assertCreated();

        $this->assertSame(2, $this->submitted()->count());
    }

    public function test_the_window_is_per_debtor(): void
    {
        [, , $debtor, $other, $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $expense->payers()->attach($other->id);

        $this->send($debtor, $expense->id)->assertCreated();
        $this->send($other, $expense->id)->assertCreated();

        $this->assertSame(2, $this->submitted()->count());
    }

    public function test_a_refused_send_tells_nobody(): void
    {
        [, $creditor, , , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);

        $this->send($creditor, $expense->id)->assertStatus(422);

        $this->assertSame(0, Notification::count());
    }

    public function test_accepting_tells_who_sent_and_the_debtor_but_not_the_creditor(): void
    {
        [, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->linkResponsible($expense->group, $debtor, $other);
        $this->send($other, $expense->id, ['user_id' => $debtor->id])->assertCreated();

        $this->decide($creditor, 'accept', $expense->id, ['user_id' => $debtor->id])->assertOk();

        $rows = $this->decided()->get();
        $this->assertEqualsCanonicalizing([$debtor->id, $other->id], $rows->pluck('user_id')->all());
        $this->assertSame('accepted', $rows[0]->data['decision']);
        $this->assertSame('150.00', $rows[0]->data['amount']);
        $this->assertSame(3, $rows[0]->data['count']);
        $this->assertSame($creditor->name, $rows[0]->data['actorName']);
    }

    public function test_when_the_debtor_sent_he_is_told_once(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->send($debtor, $expense->id)->assertCreated();

        $this->decide($creditor, 'accept', $expense->id, ['user_id' => $debtor->id])->assertOk();

        $this->assertSame([$debtor->id], $this->decided()->pluck('user_id')->all());
    }

    public function test_refusing_says_refused_and_leaves_the_reason_out(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->send($debtor, $expense->id)->assertCreated();

        $this->decide($creditor, 'refuse', $expense->id, ['user_id' => $debtor->id, 'reason' => 'motivo secreto'])->assertOk();

        $data = $this->decided()->firstOrFail()->data;
        $this->assertSame('refused', $data['decision']);
        $this->assertStringNotContainsString('secreto', json_encode($data));
    }

    public function test_when_the_creditor_sent_it_himself_only_the_debtor_hears_of_the_decision(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->linkResponsible($group, $debtor, $creditor);
        $this->send($creditor, $expense->id, ['user_id' => $debtor->id])->assertCreated();
        $this->assertSame(0, $this->submitted()->count(), 'ninguém avisa a si mesmo');

        $this->decide($creditor, 'accept', $expense->id, ['user_id' => $debtor->id])->assertOk();

        $this->assertSame([$debtor->id], $this->decided()->pluck('user_id')->all());
    }

    public function test_a_failed_decision_tells_nobody(): void
    {
        [, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->send($debtor, $expense->id)->assertCreated();
        Notification::query()->delete();

        $this->decide($other, 'accept', $expense->id, ['user_id' => $debtor->id])->assertForbidden();
        $this->decide($creditor, 'accept', $expense->id, ['user_id' => $debtor->id])->assertOk();
        $this->decide($creditor, 'accept', $expense->id, ['user_id' => $debtor->id])->assertStatus(422);

        $this->assertSame(1, $this->decided()->count());
    }

    public function test_a_notifier_failure_is_logged_without_sql_and_the_route_still_succeeds(): void
    {
        [, $creditor, $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        Log::spy();
        Notification::creating(function () {
            throw new RuntimeException('falha simulada ao gravar a notificação');
        });

        $this->send($debtor, $expense->id)->assertCreated();
        $this->decide($creditor, 'accept', $expense->id, ['user_id' => $debtor->id])->assertOk();

        $this->assertSame(3, QuotaPrepayment::whereNotNull('accepted_at')->count());
        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message, $context = []) => ($context['type'] ?? null) === 'payoff_submitted' && array_keys($context) === ['type', 'exception'])
            ->once();
        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message, $context = []) => ($context['type'] ?? null) === 'payoff_decided' && array_keys($context) === ['type', 'exception'])
            ->once();
    }
}
