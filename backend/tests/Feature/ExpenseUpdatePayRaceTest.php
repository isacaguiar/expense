<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\Quota;
use App\Models\QuotaPrepayment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Feature 20261222-update-despesa-sem-corrida-com-pagamento (BL-078): o `update()` que apaga e recria as quotas
 * relê o estado delas sob trava (`FOR UPDATE`) imediatamente antes do `delete`, e recusa sem escrever nada se
 * achar quota paga ou adiantamento; o `pay()` grava sob trava e devolve 409 se a quota sumiu.
 *
 * A "outra sessão" é simulada com `DB::beforeExecuting` (padrão de `PrepaymentRaceLocksTest`): na primeira
 * consulta `FOR UPDATE` de `ex_quotas`, antes de ela rodar, o teste grava o que o outro pedido teria acabado
 * de gravar. Sem a trava, essa consulta nunca existe e a mudança nunca é injetada; sem a releitura, ela é
 * ignorada e a quota paga seria apagada.
 */
class ExpenseUpdatePayRaceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Mesma competência das fixtures (`date_payment` 2026-08-15), como em ExpenseControllerShowUpdateDestroyTest.
        Carbon::setTestNow('2026-08-15 12:00:00');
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

    /** @return array{0: User, 1: Group, 2: Expense} */
    private function scenario(array $overrides = [], array $quotaDates = ['2026-08-15']): array
    {
        $creator = User::factory()->create();
        $group = Group::create(['name' => 'Grupo de teste', 'created_by' => $creator->id]);
        $group->members()->attach($creator->id);

        $count = count($quotaDates);
        $expense = Expense::create(array_merge([
            'create_date' => now(),
            'date_payment' => '2026-08-15',
            'description' => 'Despesa de teste',
            'expense_type' => $count > 1 ? 'IN_INSTALLMENTS' : 'IN_CASH',
            'installments' => $count,
            'total_value' => 100 * $count,
            'group_id' => $group->id,
            'user_creator_id' => $creator->id,
            'user_payer_id' => $creator->id,
            'deleted' => false,
        ], $overrides));
        $expense->payers()->attach($creator->id);

        foreach ($quotaDates as $index => $date) {
            $expense->quotas()->create(['date_expected' => $date, 'number' => $index + 1, 'paid' => false, 'value_quota' => 100]);
        }

        return [$creator, $group, $expense];
    }

    private function updateExpense(User $user, Expense $expense, array $payload)
    {
        return $this->withToken(auth('api')->login($user))->putJson("/api/expenses/{$expense->id}", $payload);
    }

    /** O outro pedido marca a quota como paga, por baixo do controller (o que o `pay()` do credor faria). */
    private function markPaid(Quota $quota): void
    {
        DB::table('ex_quotas')->where('id', $quota->id)->update(['paid' => true, 'paid_at' => now(), 'paid_by' => $quota->expense->user_payer_id]);
    }

    private function assertUntouched(Expense $expense, Quota $quota, float $total): void
    {
        $this->assertDatabaseHas('ex_quotas', ['id' => $quota->id, 'expense_id' => $expense->id, 'paid' => true, 'value_quota' => 100]);
        $this->assertSame(1, Quota::where('expense_id', $expense->id)->count());
        $this->assertEquals($total, (float) $expense->fresh()->total_value);
    }

    public function test_value_change_refuses_when_the_quota_gets_paid_between_the_read_and_the_lock(): void
    {
        [$creator, , $expense] = $this->scenario();
        $quota = $expense->quotas()->first();
        $this->onFirstQuotaLock(fn () => $this->markPaid($quota));

        $this->updateExpense($creator, $expense, ['total_value' => 150])
            ->assertStatus(422)
            ->assertJsonPath('error', 'Não é possível alterar o valor ou o tipo de uma despesa já paga.');

        $this->assertUntouched($expense, $quota, 100);
    }

    public function test_type_change_refuses_when_the_quota_gets_paid_between_the_read_and_the_lock(): void
    {
        [$creator, , $expense] = $this->scenario();
        $quota = $expense->quotas()->first();
        $this->onFirstQuotaLock(fn () => $this->markPaid($quota));

        $this->updateExpense($creator, $expense, [
            'expense_type' => 'IN_INSTALLMENTS',
            'installments' => 2,
            'quotas' => [
                ['date_expected' => '2026-08-15', 'number' => 1, 'value_quota' => 50],
                ['date_expected' => '2026-09-15', 'number' => 2, 'value_quota' => 50],
            ],
        ])
            ->assertStatus(422)
            ->assertJsonPath('error', 'Não é possível alterar o valor ou o tipo de uma despesa já paga.');

        $this->assertUntouched($expense, $quota, 100);
        $this->assertDatabaseHas('ex_expenses', ['id' => $expense->id, 'expense_type' => 'IN_CASH']);
    }

    public function test_date_change_refuses_when_the_quota_gets_paid_between_the_read_and_the_lock(): void
    {
        [$creator, , $expense] = $this->scenario();
        $quota = $expense->quotas()->first();
        $this->onFirstQuotaLock(fn () => $this->markPaid($quota));

        $this->updateExpense($creator, $expense, ['date_payment' => '2026-08-20'])->assertStatus(422);

        $this->assertUntouched($expense, $quota, 100);
        $this->assertSame('2026-08-15', $expense->fresh()->date_payment->toDateString());
    }

    public function test_installments_change_refuses_with_the_installments_text_when_a_quota_gets_paid_in_the_race(): void
    {
        [$creator, , $expense] = $this->scenario([], ['2026-08-15', '2026-09-15']);
        $quota = $expense->quotas()->orderBy('number')->first();
        $this->onFirstQuotaLock(fn () => $this->markPaid($quota));

        $this->updateExpense($creator, $expense, ['installments' => 3])
            ->assertStatus(422)
            ->assertJsonPath('error', 'Não é possível editar uma despesa parcelada depois que a primeira parcela foi paga.');

        $this->assertSame(2, Quota::where('expense_id', $expense->id)->count());
        $this->assertDatabaseHas('ex_quotas', ['id' => $quota->id, 'paid' => true]);
        $this->assertSame(2, (int) $expense->fresh()->installments);
    }

    public function test_update_refuses_when_an_accepted_prepayment_lands_between_the_read_and_the_lock(): void
    {
        [$creator, $group, $expense] = $this->scenario();
        $quota = $expense->quotas()->first();
        $debtor = User::factory()->create();
        $group->members()->attach($debtor->id);

        $this->onFirstQuotaLock(function () use ($group, $creator, $debtor, $expense, $quota) {
            $row = QuotaPrepayment::factory()->accepted()->create([
                'group_id' => $group->id, 'expense_id' => $expense->id, 'quota_id' => $quota->id,
                'user_id' => $debtor->id, 'creditor_id' => $creator->id, 'sent_by' => $debtor->id,
                'cycle_start' => '2026-08-01', 'proof_path' => "comprovantes/{$group->id}/".uniqid().'.png',
            ]);
            Storage::disk('local')->put($row->proof_path, 'IMG');
        });

        $this->updateExpense($creator, $expense, ['total_value' => 150])
            ->assertStatus(422)
            ->assertJsonPath('error', 'Esta despesa tem adiantamento e não pode ser alterada.');

        $this->assertDatabaseHas('ex_quotas', ['id' => $quota->id, 'paid' => false, 'value_quota' => 100]);
        $this->assertSame(1, QuotaPrepayment::where('quota_id', $quota->id)->count());
        $this->assertEquals(100, (float) $expense->fresh()->total_value);
    }

    public function test_update_without_race_still_regenerates_the_quotas(): void
    {
        [$creator, , $expense] = $this->scenario();

        $this->updateExpense($creator, $expense, ['total_value' => 150])->assertStatus(200);

        $this->assertEquals(150, (float) $expense->fresh()->total_value);
        $this->assertSame(1, Quota::where('expense_id', $expense->id)->count());
        $this->assertDatabaseHas('ex_quotas', ['expense_id' => $expense->id, 'number' => 1, 'paid' => false, 'value_quota' => 150]);
    }

    public function test_update_locks_the_quotas_in_id_order(): void
    {
        [$creator, , $expense] = $this->scenario([], ['2026-08-15', '2026-09-15']);
        $lockSql = null;
        DB::beforeExecuting(function (string $sql) use (&$lockSql) {
            if ($lockSql === null && str_contains($sql, 'for update') && str_contains($sql, 'ex_quotas')) {
                $lockSql = $sql;
            }
        });

        // Parcelada sem parcela paga: regenera pelo número de parcelas e toma a trava.
        $this->updateExpense($creator, $expense, ['installments' => 3])->assertStatus(200);

        $this->assertNotNull($lockSql);
        $this->assertStringContainsString('order by `id`', $lockSql, 'a ordem fixa evita ciclo de trava entre dois update() concorrentes');
    }

    public function test_update_that_does_not_regenerate_quotas_takes_no_quota_lock(): void
    {
        [$creator, , $expense] = $this->scenario();
        $locked = false;
        DB::beforeExecuting(function (string $sql) use (&$locked) {
            if (str_contains($sql, 'for update') && str_contains($sql, 'ex_quotas')) {
                $locked = true;
            }
        });

        $this->updateExpense($creator, $expense, ['description' => 'Só a descrição'])->assertStatus(200);

        $this->assertFalse($locked);
    }

    public function test_fixed_expense_update_is_left_out_of_the_lock(): void
    {
        [$creator, , $expense] = $this->scenario(['expense_type' => 'FIXED', 'installments' => 1]);
        $locked = false;
        DB::beforeExecuting(function (string $sql) use (&$locked) {
            if (str_contains($sql, 'for update') && str_contains($sql, 'ex_quotas')) {
                $locked = true;
            }
        });

        $this->updateExpense($creator, $expense, ['total_value' => 250])->assertStatus(200);

        $this->assertFalse($locked);
        $this->assertEquals(250, (float) $expense->fresh()->total_value);
    }

    /** Credor com um participante a avisar, para o aviso `expensePaid` existir caso o pagamento fosse gravado. */
    private function scenarioWithParticipant(): array
    {
        [$creator, $group, $expense] = $this->scenario();
        $participant = User::factory()->create();
        $group->members()->attach($participant->id);
        $expense->payers()->sync([$creator->id, $participant->id]);

        return [$creator, $group, $expense];
    }

    private function pay(User $creditor, Expense $expense, array $payload = [])
    {
        return $this->withToken(auth('api')->login($creditor))->withHeader('Accept', 'application/json')
            ->post("/api/expenses/{$expense->id}/pay", $payload);
    }

    public function test_pay_answers_409_and_leaves_nothing_behind_when_the_quota_vanishes_before_the_write(): void
    {
        [$creator, , $expense] = $this->scenarioWithParticipant();
        $quota = $expense->quotas()->first();
        $notificationsBefore = DB::table('ex_notifications')->count();

        // O `update()` da despesa apagou e recriou as quotas entre a resolução da quota e a gravação.
        $this->onFirstQuotaLock(function () use ($expense, $quota) {
            DB::table('ex_quotas')->where('id', $quota->id)->delete();
            $expense->quotas()->create(['date_expected' => '2026-08-15', 'number' => 1, 'paid' => false, 'value_quota' => 100]);
        });

        $this->pay($creator, $expense, ['comprovante' => UploadedFile::fake()->image('p.png')])
            ->assertStatus(409)
            ->assertJsonPath('error', 'A despesa foi alterada enquanto o pagamento era enviado. Atualize a tela e tente de novo.');

        $this->assertSame(0, Quota::where('expense_id', $expense->id)->where('paid', true)->count());
        $this->assertSame(1, Quota::where('expense_id', $expense->id)->count());
        $this->assertSame([], Storage::disk('local')->allFiles(), 'o comprovante gravado antes da trava não pode ficar órfão');
        $this->assertSame($notificationsBefore, DB::table('ex_notifications')->count(), 'sem pagamento gravado não há aviso');
    }

    public function test_pay_without_race_takes_the_quota_lock_and_pays(): void
    {
        [$creator, , $expense] = $this->scenarioWithParticipant();
        $locked = false;
        DB::beforeExecuting(function (string $sql) use (&$locked) {
            if (str_contains($sql, 'for update') && str_contains($sql, 'ex_quotas')) {
                $locked = true;
            }
        });

        $this->pay($creator, $expense, ['comprovante' => UploadedFile::fake()->image('p.png')])
            ->assertStatus(200)
            ->assertJsonPath('paid', true);

        $this->assertTrue($locked);
        $this->assertDatabaseHas('ex_quotas', ['expense_id' => $expense->id, 'paid' => true]);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }
}
