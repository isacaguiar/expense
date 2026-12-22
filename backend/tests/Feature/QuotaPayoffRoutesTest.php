<?php

namespace Tests\Feature;

use App\Exceptions\PrepaymentRefused;
use App\Models\QuotaPrepayment;
use App\Models\User;
use App\Services\QuotaPayoffService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsPrepaymentScenarios;
use Tests\TestCase;

/** TASK-972 (plan §4): as cinco rotas da quitação. "Agora" é 19/08/2026. */
class QuotaPayoffRoutesTest extends TestCase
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

    private function hit(User $caller, string $verb, $expenseId, string $suffix, array $fields = []): TestResponse
    {
        return $this->withToken(auth('api')->login($caller))->withHeader('Accept', 'application/json')
            ->{$verb}("/api/expenses/{$expenseId}/payoff{$suffix}", $fields);
    }

    private function send(User $caller, $expenseId, array $fields = []): TestResponse
    {
        return $this->hit($caller, 'post', $expenseId, '', $fields + ['comprovante' => UploadedFile::fake()->image('p.png')]);
    }

    private function files(): array
    {
        return Storage::disk('local')->allFiles();
    }

    public function test_quote_returns_total_and_lists(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);

        $this->hit($debtor, 'getJson', $expense->id, '')->assertOk()
            ->assertJsonPath('total', 150)->assertJsonPath('count', 3)
            ->assertJsonPath('quotas.0.number', 2)->assertJsonPath('excluded', []);
    }

    public function test_the_debtor_sends_and_one_row_per_quota_is_created(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);

        $this->send($debtor, $expense->id, ['descricao' => 'tudo'])->assertCreated()
            ->assertJsonPath('payoff.total', 150)->assertJsonPath('payoff.count', 3)->assertJsonPath('payoff.status', 'pending');

        $this->assertSame(3, QuotaPrepayment::whereNotNull('batch_id')->count());
        $this->assertCount(1, $this->files());
    }

    public function test_order_404_then_422_validation_then_403_then_422_rule_then_404_no_batch(): void
    {
        [, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $outsider = User::factory()->create();

        // 404: despesa de fora, inexistente, id torto.
        $this->send($outsider, $expense->id)->assertNotFound();
        $this->send($debtor, 999999)->assertNotFound();
        $this->send($debtor, '5abc')->assertNotFound();

        // 422 de validação antes do 403: sem comprovante, mesmo de quem não pode.
        $this->hit($other, 'post', $expense->id, '', ['user_id' => $debtor->id])->assertStatus(422)->assertJsonValidationErrors('comprovante');

        // 403 antes de qualquer regra, sem gravar arquivo.
        $this->send($other, $expense->id, ['user_id' => $debtor->id])->assertForbidden();
        $this->assertSame([], $this->files());

        // 422 de regra (credor não quita) sem gravar arquivo.
        $this->send($creditor, $expense->id)->assertStatus(422);
        $this->assertSame([], $this->files());

        // 404 sem lote.
        $this->hit($creditor, 'postJson', $expense->id, '/accept', ['user_id' => $debtor->id])->assertNotFound();
    }

    public function test_the_file_is_deleted_when_the_rule_refuses_after_the_upload(): void
    {
        [, , $debtor, , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->app->bind(QuotaPayoffService::class, fn () => new class(app(\App\Services\QuotaPrepaymentService::class)) extends QuotaPayoffService
        {
            public function submit($expense, int $debtorId, int $senderId, string $path, ?string $note): array
            {
                throw new PrepaymentRefused('corrida');
            }
        });

        $this->send($debtor, $expense->id)->assertStatus(422)->assertJsonPath('error', 'corrida');

        $this->assertSame([], $this->files());
    }

    public function test_accept_refuse_and_withdraw_flow(): void
    {
        [, $creditor, $debtor, $other, $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->send($debtor, $expense->id)->assertCreated();

        $this->hit($other, 'postJson', $expense->id, '/accept', ['user_id' => $debtor->id])->assertForbidden();
        $this->hit($debtor, 'postJson', $expense->id, '/refuse', ['user_id' => $debtor->id])->assertForbidden();
        $this->hit($creditor, 'postJson', $expense->id, '/refuse', ['user_id' => $debtor->id, 'reason' => str_repeat('a', 501)])->assertStatus(422);
        $this->hit($creditor, 'postJson', $expense->id, '/accept', [])->assertStatus(422);

        $this->hit($creditor, 'postJson', $expense->id, '/refuse', ['user_id' => $debtor->id, 'reason' => 'não bate'])
            ->assertOk()->assertJsonPath('status', 'refused')->assertJsonPath('count', 3);
        $this->hit($creditor, 'postJson', $expense->id, '/accept', ['user_id' => $debtor->id])->assertStatus(422);

        $this->send($debtor, $expense->id)->assertCreated();
        $this->hit($creditor, 'postJson', $expense->id, '/accept', ['user_id' => $debtor->id])
            ->assertOk()->assertJsonPath('status', 'accepted')->assertJsonPath('count', 3);

        $this->hit($debtor, 'deleteJson', $expense->id, '?user_id='.$debtor->id)->assertStatus(422);
    }

    public function test_withdraw_route_checks_who_and_deletes_the_file(): void
    {
        [, , $debtor, $other, $expense] = $this->prepaymentScenario(self::FOUR, paid: false);
        $this->send($debtor, $expense->id)->assertCreated();

        $this->hit($other, 'deleteJson', $expense->id, '?user_id='.$debtor->id)->assertForbidden();
        $this->hit($debtor, 'deleteJson', $expense->id, '?user_id='.$debtor->id)->assertOk()->assertJsonPath('count', 3);

        $this->assertSame([], $this->files());
        $this->hit($debtor, 'deleteJson', $expense->id, '?user_id='.$debtor->id)->assertStatus(422);
    }

    public function test_the_routes_sit_behind_jwt_auth(): void
    {
        [, , , , $expense] = $this->prepaymentScenario(self::FOUR, paid: false);

        $this->getJson("/api/expenses/{$expense->id}/payoff")->assertUnauthorized();
        $this->postJson("/api/expenses/{$expense->id}/payoff/accept")->assertUnauthorized();

        foreach (Route::getRoutes() as $route) {
            if (str_contains($route->uri(), 'payoff')) {
                $this->assertContains('jwt.auth', $route->gatherMiddleware(), $route->uri());
            }
        }
    }
}
