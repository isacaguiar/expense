<?php

namespace Tests\Feature;

use App\Models\QuotaPrepayment;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * TASK-690 (feature 20261129-adiantamento-de-parcela, plan §1): o model e a factory de
 * `ex_quota_prepayments`, o estado derivado e o índice único `(quota_id, user_id)`.
 */
class QuotaPrepaymentModelTest extends TestCase
{
    use DatabaseTransactions;

    // --- a factory ---------------------------------------------------------

    public function test_the_factory_creates_a_valid_pending_row(): void
    {
        $prepayment = QuotaPrepayment::factory()->create();

        $fresh = $prepayment->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame(QuotaPrepayment::STATUS_PENDING, $fresh->status());
        $this->assertSame(50.0, $fresh->amount);
        $this->assertSame('2026-08-01', $fresh->cycle_start->toDateString());
        $this->assertNotNull($fresh->sent_at);
        $this->assertNotEquals($fresh->user_id, $fresh->creditor_id);
        $this->assertSame($fresh->user_id, $fresh->sent_by);
    }

    public function test_the_factory_chain_points_to_a_paid_quota_of_the_same_group(): void
    {
        $prepayment = QuotaPrepayment::factory()->create();

        $this->assertTrue((bool) $prepayment->quota->paid);
        $this->assertSame($prepayment->expense_id, $prepayment->quota->expense_id);
        $this->assertSame($prepayment->group_id, $prepayment->quota->expense->group_id);
        $this->assertSame($prepayment->creditor_id, $prepayment->quota->expense->user_payer_id);
        $this->assertSame($prepayment->user_id, $prepayment->user->id);
        $this->assertSame($prepayment->creditor_id, $prepayment->creditor->id);
        $this->assertSame($prepayment->sent_by, $prepayment->sentByUser->id);
    }

    // --- o estado derivado -------------------------------------------------

    public function test_a_row_without_decision_is_pending(): void
    {
        $this->assertSame(QuotaPrepayment::STATUS_PENDING, QuotaPrepayment::factory()->create()->status());
    }

    public function test_accepted_at_makes_it_accepted(): void
    {
        $this->assertSame(QuotaPrepayment::STATUS_ACCEPTED, QuotaPrepayment::factory()->accepted()->create()->status());
    }

    public function test_refused_at_makes_it_refused(): void
    {
        $prepayment = QuotaPrepayment::factory()->refused('Não recebi')->create();

        $this->assertSame(QuotaPrepayment::STATUS_REFUSED, $prepayment->status());
        $this->assertSame('Não recebi', $prepayment->fresh()->refusal_reason);
    }

    public function test_withdrawn_at_makes_it_withdrawn(): void
    {
        $this->assertSame(QuotaPrepayment::STATUS_WITHDRAWN, QuotaPrepayment::factory()->withdrawn()->create()->status());
    }

    public function test_the_status_follows_the_precedence_withdrawn_then_refused_then_accepted(): void
    {
        $all = QuotaPrepayment::factory()->accepted()->refused()->withdrawn()->create();
        $this->assertSame(QuotaPrepayment::STATUS_WITHDRAWN, $all->status());

        $refusedAndAccepted = QuotaPrepayment::factory()->accepted()->refused()->create();
        $this->assertSame(QuotaPrepayment::STATUS_REFUSED, $refusedAndAccepted->status());
    }

    // --- o escopo `accepted` -----------------------------------------------

    public function test_the_accepted_scope_returns_only_accepted_rows(): void
    {
        $pending = QuotaPrepayment::factory()->create();
        $accepted = QuotaPrepayment::factory()->accepted()->create();
        $refused = QuotaPrepayment::factory()->refused()->create();
        $withdrawn = QuotaPrepayment::factory()->withdrawn()->create();
        // Aceito e depois retirado (ou recusado) não conta: o estado é o da precedência.
        $acceptedThenWithdrawn = QuotaPrepayment::factory()->accepted()->withdrawn()->create();

        $ids = QuotaPrepayment::query()->accepted()
            ->whereIn('id', [$pending->id, $accepted->id, $refused->id, $withdrawn->id, $acceptedThenWithdrawn->id])
            ->pluck('id')
            ->all();

        $this->assertSame([$accepted->id], $ids);
    }

    // --- o índice único ----------------------------------------------------

    public function test_a_second_row_for_the_same_quota_and_user_is_refused_by_the_unique_index(): void
    {
        $first = QuotaPrepayment::factory()->create();

        $this->expectException(QueryException::class);

        // Savepoint: a violação não pode estragar a transação do teste.
        DB::transaction(fn () => QuotaPrepayment::factory()->create([
            'group_id' => $first->group_id,
            'expense_id' => $first->expense_id,
            'quota_id' => $first->quota_id,
            'user_id' => $first->user_id,
            'creditor_id' => $first->creditor_id,
        ]));
    }

    public function test_the_same_quota_accepts_a_row_per_participant(): void
    {
        $first = QuotaPrepayment::factory()->create();
        $other = \App\Models\User::factory()->create();

        $second = QuotaPrepayment::factory()->create([
            'group_id' => $first->group_id,
            'expense_id' => $first->expense_id,
            'quota_id' => $first->quota_id,
            'user_id' => $other->id,
            'creditor_id' => $first->creditor_id,
        ]);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, QuotaPrepayment::where('quota_id', $first->quota_id)->count());
    }

    // --- sent_at não é reescrito -------------------------------------------

    /**
     * `sent_at` é a data de **envio**; um `UPDATE` que não o lista (a decisão do credor) não pode mexer
     * nele. Aqui o banco de teste tem `explicit_defaults_for_timestamp` ligado; o caso desligado está em
     * `QuotaPrepaymentMigrationTest`.
     */
    public function test_an_update_that_does_not_list_sent_at_keeps_it(): void
    {
        $prepayment = QuotaPrepayment::factory()->create(['sent_at' => '2026-08-12 09:30:00']);

        DB::table('ex_quota_prepayments')->where('id', $prepayment->id)->update(['accepted_at' => '2026-08-13 10:00:00']);

        $this->assertSame(
            '2026-08-12 09:30:00',
            (string) DB::table('ex_quota_prepayments')->where('id', $prepayment->id)->value('sent_at')
        );
    }
}
