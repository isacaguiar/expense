<?php

namespace Tests\Feature;

use App\Models\QuotaPrepayment;
use App\Services\QuotaPrepaymentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/**
 * TASK-967 (feature 20261222-quitacao-antecipada-despesa-parcelada, plan §1): a coluna `batch_id` de
 * `ex_quota_prepayments`, o `inBatch` da factory e o `submit` que solta a linha de um lote.
 */
class QuotaPrepaymentBatchColumnTest extends TestCase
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

    public function test_the_table_has_a_nullable_batch_id_column_and_an_index(): void
    {
        $this->assertTrue(Schema::hasColumn('ex_quota_prepayments', 'batch_id'));
        $this->assertTrue(collect(Schema::getIndexes('ex_quota_prepayments'))->pluck('name')->contains('quota_prepayments_batch_index'));
    }

    public function test_a_plain_prepayment_has_no_batch(): void
    {
        $this->assertNull(QuotaPrepayment::factory()->create()->fresh()->batch_id);
    }

    public function test_in_batch_stores_the_uuid_and_the_model_accepts_it_as_fillable(): void
    {
        $id = '0b6d5f0e-5d33-4e0a-9c1a-2f6f0a1b7c11';

        $this->assertSame($id, QuotaPrepayment::factory()->inBatch($id)->create()->fresh()->batch_id);
        $this->assertContains('batch_id', (new QuotaPrepayment)->getFillable());
    }

    public function test_resending_a_refused_batch_row_as_a_single_prepayment_releases_it_from_the_batch(): void
    {
        [$group, $creditor, $debtor, , $expense, $quota] = $this->prepaymentScenario();
        $row = QuotaPrepayment::factory()->inBatch('0b6d5f0e-5d33-4e0a-9c1a-2f6f0a1b7c11')->refused()->create([
            'group_id' => $group->id,
            'expense_id' => $expense->id,
            'quota_id' => $quota->id,
            'user_id' => $debtor->id,
            'creditor_id' => $creditor->id,
        ]);
        Storage::disk('local')->put("comprovantes/{$group->id}/novo.jpg", 'x');

        $result = app(QuotaPrepaymentService::class)->submit($expense, $debtor->id, 0, $debtor->id, "comprovantes/{$group->id}/novo.jpg", null);

        $this->assertSame($row->id, $result['prepayment']->id, 'a linha é reaproveitada');
        $this->assertNull($row->fresh()->batch_id);
    }
}
