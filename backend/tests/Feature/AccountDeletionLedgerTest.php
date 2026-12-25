<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccountLifecycleService;
use App\Support\DeletionLedger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * TASK-1035 (feature 20261225-politica-backup-banco-producao, plan §3.1, R8, D5): a exclusão grava uma linha só com
 * `user_id` e `at` num arquivo fora do banco; bloqueio e conta já excluída não gravam; falha de escrita não desfaz.
 */
class AccountDeletionLedgerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function lines(): array
    {
        $disk = Storage::disk('local');

        return $disk->exists(DeletionLedger::PATH)
            ? array_values(array_filter(preg_split('/\R/', $disk->get(DeletionLedger::PATH))))
            : [];
    }

    public function test_a_deletion_appends_one_line_with_only_user_id_and_at(): void
    {
        $user = User::factory()->create();

        app(AccountLifecycleService::class)->anonymize($user);

        $lines = $this->lines();
        $this->assertCount(1, $lines);
        $data = json_decode($lines[0], true);
        $this->assertSame(['user_id', 'at'], array_keys($data));
        $this->assertSame($user->id, $data['user_id']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $data['at']);
        $this->assertStringNotContainsString($user->email, $lines[0]);
    }

    public function test_an_already_deleted_account_does_not_append_again(): void
    {
        $user = User::factory()->create();
        $service = app(AccountLifecycleService::class);

        $service->anonymize($user);
        $service->anonymize($user->fresh());

        $this->assertCount(1, $this->lines());
    }

    public function test_a_dry_run_does_not_write(): void
    {
        $user = User::factory()->create();

        app(AccountLifecycleService::class)->anonymize($user, dryRun: true);

        $this->assertSame([], $this->lines());
    }

    public function test_a_write_failure_does_not_undo_the_deletion_and_logs_only_the_class(): void
    {
        $user = User::factory()->create();
        // `ledger` existindo como arquivo impede criar o diretório.
        Storage::disk('local')->put('ledger', 'ocupado');

        Log::spy();

        app(AccountLifecycleService::class)->anonymize($user);

        $this->assertNotNull($user->fresh()->anonymized_at);
        Log::shouldHaveReceived('error')->withArgs(function ($message, $context) use ($user) {
            return $message === 'Falha ao gravar o registro de conta excluída'
                && $context === ['user_id' => $user->id, 'exception' => \RuntimeException::class];
        })->once();
    }

    public function test_read_returns_unique_ids_and_counts_malformed_lines(): void
    {
        Storage::disk('local')->put(DeletionLedger::PATH, implode("\n", [
            '{"user_id":5,"at":"2026-12-25T10:00:00Z"}',
            'isto não é json',
            '{"user_id":5,"at":"2026-12-26T10:00:00Z"}',
            '{"user_id":"7"}',
            '{"user_id":9,"at":"2026-12-27T10:00:00Z"}',
            '',
        ]));

        $this->assertSame(['ids' => [5, 9], 'ignored' => 2], DeletionLedger::read());
    }

    public function test_read_without_file_returns_empty(): void
    {
        $this->assertSame(['ids' => [], 'ignored' => 0], DeletionLedger::read());
    }
}
