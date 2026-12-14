<?php

namespace Tests\Feature;

use App\Models\GroupCycleSnapshot;
use App\Models\Quota;
use App\Models\QuotaPrepayment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/**
 * TASK-698 (feature 20261129-adiantamento-de-parcela, plan §5): `summary`, `close` e `reopen` trazem
 * `prepayments` e `canPrepay` só quando aplicável; só as partes leem arquivo, nota e motivo.
 */
class PrepaymentResponseDecoratorTest extends TestCase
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

    private function prepay($group, $creditor, $debtor, $expense, Quota $quota, string $state = 'pending', array $extra = []): QuotaPrepayment
    {
        $factory = QuotaPrepayment::factory();
        if ($state !== 'pending') {
            $factory = $factory->{$state}();
        }

        $row = $factory->create($extra + [
            'group_id' => $group->id, 'expense_id' => $expense->id, 'quota_id' => $quota->id,
            'user_id' => $debtor->id, 'creditor_id' => $creditor->id, 'sent_by' => $debtor->id,
            'cycle_start' => '2026-08-01', 'note' => 'Pix do almoço', 'proof_path' => "comprovantes/{$group->id}/".uniqid().'.png',
        ]);
        Storage::disk('local')->put($row->proof_path, 'IMG');

        return $row;
    }

    private function summary(User $viewer, $group): TestResponse
    {
        return $this->withToken(auth('api')->login($viewer))->getJson("/api/groups/{$group->id}/expenses/summary?cycles_ago=0")->assertOk();
    }

    private function entry(TestResponse $response, $expense): array
    {
        return collect($response->json('expenses'))->firstWhere('id', $expense->id);
    }

    public function test_an_expense_without_a_prepayment_gets_neither_key_for_the_creditor(): void
    {
        [$group, $creditor, , , $expense] = $this->prepaymentScenario();

        $entry = $this->entry($this->summary($creditor, $group), $expense);

        $this->assertArrayNotHasKey('prepayments', $entry);
        $this->assertArrayNotHasKey('canPrepay', $entry);
    }

    public function test_each_status_is_reported_to_the_creditor_with_the_file_and_the_note(): void
    {
        foreach (['pending', 'accepted', 'refused', 'withdrawn'] as $state) {
            [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
            $this->prepay($group, $creditor, $debtor, $expense, $quota, $state, $state === 'refused' ? ['refusal_reason' => 'Foto cortada'] : []);

            $item = $this->entry($this->summary($creditor, $group), $expense)['prepayments'][0];

            $this->assertSame($state, $item['status']);
            $this->assertSame($debtor->id, $item['userId']);
            $this->assertSame($debtor->name, $item['userName']);
            $this->assertEquals(50, $item['amount']);
            $this->assertSame(['id' => $debtor->id, 'name' => $debtor->name], $item['sentBy']);
            $this->assertSame('Pix do almoço', $item['note']);
            $this->assertSame($state === 'refused' ? 'Foto cortada' : null, $item['refusalReason']);
            $this->assertSame($state !== 'withdrawn', $item['proofUrl'] !== null, $state);
        }
    }

    public function test_a_pending_prepayment_of_a_cycle_that_stopped_deciding_is_expired(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->prepay($group, $creditor, $debtor, $expense, $quota);
        $this->closeCycleManually($group, '2026-08-01', '2026-08-31');

        $this->assertSame('expired', $this->entry($this->summary($creditor, $group), $expense)['prepayments'][0]['status']);
    }

    public function test_only_the_parties_read_the_file_the_note_and_the_reason(): void
    {
        [$group, $creditor, $debtor, $other, $expense, $quota] = $this->prepaymentScenario();
        $this->linkResponsible($group, $debtor, $other);
        $this->prepay($group, $creditor, $debtor, $expense, $quota, 'refused', ['sent_by' => $other->id, 'refusal_reason' => 'Ilegível']);
        $stranger = User::factory()->create();
        $group->members()->attach($stranger->id);

        foreach ([$creditor, $debtor, $other] as $party) {
            $item = $this->entry($this->summary($party, $group), $expense)['prepayments'][0];
            $this->assertNotNull($item['proofUrl']);
            $this->assertSame('Pix do almoço', $item['note']);
            $this->assertSame('Ilegível', $item['refusalReason']);
        }

        $item = $this->entry($this->summary($stranger, $group), $expense)['prepayments'][0];
        $this->assertSame('refused', $item['status']);
        $this->assertEquals(50, $item['amount']);
        $this->assertNull($item['proofUrl']);
        $this->assertNull($item['note']);
        $this->assertNull($item['refusalReason']);
    }

    public function test_the_signed_url_downloads_the_file_for_a_party(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $row = $this->prepay($group, $creditor, $debtor, $expense, $quota);

        $url = $this->entry($this->summary($debtor, $group), $expense)['prepayments'][0]['proofUrl'];

        $this->get($url)->assertOk();
        $this->get(preg_replace('/signature=[^&]+/', 'signature=falsa', $url))->assertForbidden();
        $this->get(str_replace("/groups/{$group->id}/proofs/", '/groups/999999/proofs/', $url))->assertForbidden();

        $row->forceFill(['withdrawn_at' => now()])->save();
        $this->get($url)->assertNotFound();
    }

    public function test_the_download_checks_that_the_prepayment_belongs_to_the_group(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $row = $this->prepay($group, $creditor, $debtor, $expense, $quota);
        $other = \App\Models\Group::create(['name' => 'Outro', 'created_by' => $creditor->id]);

        $forged = \Illuminate\Support\Facades\URL::temporarySignedRoute('proofs.show', now()->addMinutes(5), [
            'groupId' => $other->id, 'type' => 'prepayment', 'id' => $row->id,
        ]);

        $this->get($forged)->assertNotFound();
    }

    public function test_can_prepay_is_true_for_the_debtor_and_for_who_pays_for_him_only(): void
    {
        [$group, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario();

        $this->assertTrue($this->entry($this->summary($debtor, $group), $expense)['canPrepay']);
        $this->assertArrayNotHasKey('canPrepay', $this->entry($this->summary($creditor, $group), $expense));
        $this->assertArrayNotHasKey('canPrepay', $this->entry($this->summary($other, $group), $expense));

        $this->linkResponsible($group, $debtor, $other);

        $this->assertTrue($this->entry($this->summary($other, $group), $expense)['canPrepay']);
    }

    public function test_the_creditor_never_gets_can_prepay_even_when_he_pays_for_the_debtor(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();
        $this->linkResponsible($group, $debtor, $creditor);

        $this->assertArrayNotHasKey('canPrepay', $this->entry($this->summary($creditor, $group), $expense));
    }

    public function test_a_prepayment_shows_only_in_the_cycle_of_its_installment(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario(['2026-08-10', '2026-09-10']);
        $future = $expense->quotas()->where('number', 2)->first();
        $this->prepay($group, $creditor, $debtor, $expense, $future, 'pending', ['cycle_start' => '2026-09-01']);

        $this->assertArrayNotHasKey('prepayments', $this->entry($this->summary($creditor, $group), $expense), 'agosto não mostra o adiantamento de setembro');
        $september = $this->withToken(auth('api')->login($creditor))->getJson("/api/groups/{$group->id}/expenses/summary?cycles_ago=-1")->assertOk();
        $this->assertCount(1, $this->entry($september, $expense)['prepayments']);
    }

    public function test_can_prepay_goes_away_with_a_pending_or_accepted_prepayment_and_returns_after_a_refusal(): void
    {
        foreach (['pending' => false, 'accepted' => false, 'refused' => true, 'withdrawn' => true] as $state => $expected) {
            [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
            $this->prepay($group, $creditor, $debtor, $expense, $quota, $state);

            $entry = $this->entry($this->summary($debtor, $group), $expense);

            $this->assertSame($expected, $entry['canPrepay'] ?? false, $state);
        }
    }

    public function test_can_prepay_needs_a_paid_installment_that_was_not_born_paid_in_an_open_cycle(): void
    {
        [$group, , $debtor, , $unpaid] = $this->prepaymentScenario(['2026-08-10'], false);
        $this->assertArrayNotHasKey('canPrepay', $this->entry($this->summary($debtor, $group), $unpaid));

        [$group, , $debtor, , $born, $quota] = $this->prepaymentScenario();
        $quota->update(['born_paid' => true]);
        $this->assertArrayNotHasKey('canPrepay', $this->entry($this->summary($debtor, $group), $born));

        [$group, , $debtor, , $closed] = $this->prepaymentScenario();
        $this->closeCycleManually($group, '2026-08-01', '2026-08-31');
        $this->assertArrayNotHasKey('canPrepay', $this->entry($this->summary($debtor, $group), $closed));
    }

    public function test_close_and_reopen_carry_the_prepayments(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->prepay($group, $creditor, $debtor, $expense, $quota);
        $token = auth('api')->login($creditor);

        $closed = $this->withToken($token)->postJson("/api/groups/{$group->id}/expenses/close")->assertOk();
        $this->assertSame('expired', $this->entry($closed, $expense)['prepayments'][0]['status'], 'fechado à mão: o pendente expira');

        $reopened = $this->withToken($token)->postJson("/api/groups/{$group->id}/expenses/reopen")->assertOk();
        $this->assertSame('pending', $this->entry($reopened, $expense)['prepayments'][0]['status'], 'reaberto: volta a pendente');
    }

    public function test_close_and_reopen_carry_can_prepay_for_the_debtor(): void
    {
        [$group, $creditor, $debtor, , $expense] = $this->prepaymentScenario();

        $reopenedFirst = $this->withToken(auth('api')->login($creditor))->postJson("/api/groups/{$group->id}/expenses/close")->assertOk();
        $this->assertArrayNotHasKey('canPrepay', $this->entry($reopenedFirst, $expense), 'ciclo fechado: ninguém adianta');

        $reopened = $this->withToken(auth('api')->login($creditor))->postJson("/api/groups/{$group->id}/expenses/reopen")->assertOk();
        $this->assertArrayNotHasKey('canPrepay', $this->entry($reopened, $expense), 'o credor nunca recebe');

        $this->assertTrue($this->entry($this->summary($debtor, $group), $expense)['canPrepay']);
    }

    public function test_the_keys_never_reach_the_snapshot(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->prepay($group, $creditor, $debtor, $expense, $quota, 'accepted');
        $this->extraExpense($group, $creditor, $debtor, 1); // paga e sem acerto: o ciclo não sela

        $this->withToken(auth('api')->login($creditor))->postJson("/api/groups/{$group->id}/expenses/close")->assertOk();

        $stored = collect(GroupCycleSnapshot::where('group_id', $group->id)->firstOrFail()->expenses)->firstWhere('id', $expense->id);
        $this->assertArrayNotHasKey('prepayments', $stored);
        $this->assertArrayNotHasKey('canPrepay', $stored);
        $this->assertArrayHasKey('prepaid', $stored, 'o desconto aceito segue no snapshot');
    }

    public function test_the_number_of_prepayment_queries_does_not_grow_with_the_expenses(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $this->prepay($group, $creditor, $debtor, $expense, $quota);
        $one = $this->countPrepaymentSelects(fn () => $this->summary($debtor, $group));

        foreach ([1, 2] as $i) {
            [, , , , $more, $moreQuota] = [null, null, null, null, ...$this->extraExpense($group, $creditor, $debtor, $i)];
            $this->prepay($group, $creditor, $debtor, $more, $moreQuota);
        }
        $three = $this->countPrepaymentSelects(fn () => $this->summary($debtor, $group));

        $this->assertSame($one, $three);
        $this->assertSame(2, $three, 'o cálculo (aceitos) e o decorador: uma consulta cada');
    }

    /** @return array{0: \App\Models\Expense, 1: Quota} */
    private function extraExpense($group, $creditor, $debtor, int $n): array
    {
        $expense = \App\Models\Expense::create([
            'create_date' => now(), 'date_payment' => '2026-08-1'.$n, 'description' => "Extra {$n}", 'expense_type' => 'IN_CASH',
            'installments' => 1, 'total_value' => 40, 'group_id' => $group->id, 'user_creator_id' => $creditor->id,
            'user_payer_id' => $creditor->id, 'deleted' => false,
        ]);
        $expense->payers()->sync([$creditor->id, $debtor->id]);
        $quota = $expense->quotas()->create(['date_expected' => '2026-08-1'.$n, 'number' => 1, 'paid' => true, 'value_quota' => 40]);

        return [$expense, $quota];
    }

    private function countPrepaymentSelects(callable $fn): int
    {
        $count = 0;
        DB::listen(function ($query) use (&$count) {
            if (str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'ex_quota_prepayments')) {
                $count++;
            }
        });

        $fn();

        return $count;
    }
}
