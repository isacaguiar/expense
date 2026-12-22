<?php

namespace Tests\Feature;

use App\Exceptions\PrepaymentRefused;
use App\Models\QuotaPrepayment;
use App\Models\User;
use App\Services\QuotaPayoffService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/** TASK-971 (plan §3): retirar o lote e as rotas de linha da 075 recusando linha de lote. "Agora" é 19/08/2026. */
class QuotaPayoffServiceWithdrawTest extends TestCase
{
    use BuildsPrepaymentScenarios;
    use DatabaseTransactions;

    private const FOUR = ['2026-07-10', '2026-08-10', '2026-09-10', '2026-10-10'];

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

    private function service(): QuotaPayoffService
    {
        return app(QuotaPayoffService::class);
    }

    private function submitted(): array
    {
        [$group, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $path = "comprovantes/{$group->id}/a.jpg";
        Storage::disk('local')->put($path, 'x');
        $this->service()->submit($expense, $debtor->id, $debtor->id, $path, null);

        return [$group, $creditor, $debtor, $other, $expense, $path];
    }

    private function assertHttp(int $status, callable $action): void
    {
        try {
            $action();
            $this->fail("esperava HTTP {$status}");
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    private function route(User $caller, string $verb, int $expenseId, string $suffix, array $fields): TestResponse
    {
        return $this->withToken(auth('api')->login($caller))->withHeader('Accept', 'application/json')
            ->{$verb}("/api/expenses/{$expenseId}/prepayment{$suffix}", $fields);
    }

    public function test_the_sender_withdraws_every_unaccepted_row_and_the_file_goes(): void
    {
        [$group, , $debtor, , $expense, $path] = $this->submitted();

        $rows = $this->service()->withdraw($expense, $debtor->id, $debtor->id);

        $this->assertCount(3, $rows);
        $this->assertSame([QuotaPrepayment::STATUS_WITHDRAWN], QuotaPrepayment::all()->map->status()->unique()->all());
        Storage::disk('local')->assertMissing($path);
    }

    public function test_the_responsible_who_sent_it_can_withdraw(): void
    {
        [$group, , $debtor, $other, $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->linkResponsible($group, $debtor, $other);
        $path = "comprovantes/{$group->id}/a.jpg";
        Storage::disk('local')->put($path, 'x');
        $this->service()->submit($expense, $debtor->id, $other->id, $path, null);

        $this->assertCount(3, $this->service()->withdraw($expense, $debtor->id, $other->id));
    }

    public function test_a_stranger_gets_403_and_nothing_changes(): void
    {
        [, $creditor, $debtor, $other, $expense] = $this->submitted();

        $this->assertHttp(403, fn () => $this->service()->withdraw($expense, $debtor->id, $other->id));
        $this->assertHttp(403, fn () => $this->service()->withdraw($expense, $debtor->id, $creditor->id));
        $this->assertSame([QuotaPrepayment::STATUS_PENDING], QuotaPrepayment::all()->map->status()->unique()->all());
    }

    public function test_accepted_rows_are_never_withdrawn_and_the_file_stays(): void
    {
        [$group, $creditor, $debtor, , $expense, $path] = $this->submitted();
        $this->closeCycleManually($group, '2026-09-01', '2026-09-30');
        $this->service()->accept($expense, $debtor->id, $creditor->id);

        $rows = $this->service()->withdraw($expense, $debtor->id, $debtor->id);

        // Só a linha expirada de setembro sai; as aceitas ficam e seguram o arquivo.
        $this->assertCount(1, $rows);
        $this->assertSame(2, QuotaPrepayment::whereNull('withdrawn_at')->whereNotNull('accepted_at')->count());
        Storage::disk('local')->assertExists($path);
    }

    public function test_everything_accepted_or_already_withdrawn_is_422(): void
    {
        [, $creditor, $debtor, , $expense] = $this->submitted();
        $this->service()->withdraw($expense, $debtor->id, $debtor->id);

        $this->expectException(PrepaymentRefused::class);
        $this->service()->withdraw($expense, $debtor->id, $debtor->id);
    }

    public function test_an_accepted_batch_cannot_be_withdrawn(): void
    {
        [, $creditor, $debtor, , $expense] = $this->submitted();
        $this->service()->accept($expense, $debtor->id, $creditor->id);

        $this->expectException(PrepaymentRefused::class);
        $this->service()->withdraw($expense, $debtor->id, $debtor->id);
    }

    public function test_refused_rows_are_withdrawn_too(): void
    {
        [, $creditor, $debtor, , $expense] = $this->submitted();
        $this->service()->refuse($expense, $debtor->id, $creditor->id);

        $this->assertCount(3, $this->service()->withdraw($expense, $debtor->id, $debtor->id));
    }

    public function test_no_batch_gives_404(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);

        $this->assertHttp(404, fn () => $this->service()->withdraw($expense, $debtor->id, $debtor->id));
    }

    /** Um lote antigo recusado do `$oldSender` sobra na parcela 4 (ciclo fechado depois); o lote novo é do devedor. */
    private function oldBatchLeftover(): array
    {
        [$group, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->linkResponsible($group, $debtor, $other);
        $oldPath = "comprovantes/{$group->id}/old.jpg";
        Storage::disk('local')->put($oldPath, 'x');
        $this->service()->submit($expense, $debtor->id, $other->id, $oldPath, null);
        $this->service()->refuse($expense, $debtor->id, $creditor->id);
        $this->closeCycleManually($group, '2026-10-01', '2026-10-31');

        Carbon::setTestNow('2026-08-20');
        $newPath = "comprovantes/{$group->id}/new.jpg";
        Storage::disk('local')->put($newPath, 'x');
        $this->service()->submit($expense, $debtor->id, $debtor->id, $newPath, null);

        return [$group, $creditor, $debtor, $other, $expense, $oldPath, $newPath];
    }

    public function test_the_sender_of_an_old_batch_cannot_withdraw_the_new_batch_of_someone_else(): void
    {
        [, , $debtor, $other, $expense, , $newPath] = $this->oldBatchLeftover();

        $this->assertHttp(403, fn () => $this->service()->withdraw($expense, $debtor->id, $other->id));

        $this->assertSame(2, QuotaPrepayment::whereNull('withdrawn_at')->whereNull('refused_at')->count());
        Storage::disk('local')->assertExists($newPath);
    }

    public function test_withdrawing_the_new_batch_leaves_the_old_leftover_row_alone(): void
    {
        [, , $debtor, , $expense, $oldPath] = $this->oldBatchLeftover();

        $rows = $this->service()->withdraw($expense, $debtor->id, $debtor->id);

        $this->assertCount(2, $rows);
        $this->assertSame(1, QuotaPrepayment::whereNull('withdrawn_at')->count(), 'sobrou a linha refusada do lote antigo');
        Storage::disk('local')->assertExists($oldPath);
    }

    public function test_deciding_acts_on_the_latest_batch_only(): void
    {
        [, $creditor, $debtor, , $expense] = $this->oldBatchLeftover();

        $result = $this->service()->accept($expense, $debtor->id, $creditor->id);

        $this->assertCount(2, $result['decided']);
        $this->assertSame(0, $result['expired']);
        $this->assertSame(QuotaPrepayment::STATUS_REFUSED, QuotaPrepayment::where('cycle_start', '2026-10-01')->firstOrFail()->status());
    }

    public function test_the_075_routes_refuse_a_batch_row_with_422(): void
    {
        [, $creditor, $debtor, , $expense] = $this->submitted();
        $fields = ['user_id' => $debtor->id, 'cycles_ago' => 0];

        $this->route($creditor, 'postJson', $expense->id, '/accept', $fields)->assertStatus(422);
        $this->route($creditor, 'postJson', $expense->id, '/refuse', $fields)->assertStatus(422);
        $this->route($debtor, 'deleteJson', $expense->id, '?'.http_build_query($fields), [])->assertStatus(422);

        $this->assertSame([QuotaPrepayment::STATUS_PENDING], QuotaPrepayment::all()->map->status()->unique()->all());
    }
}
