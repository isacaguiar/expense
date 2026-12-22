<?php

namespace Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * TASK-690 (feature 20261129-adiantamento-de-parcela, plan §1): a estrutura de `ex_quota_prepayments` e a
 * armadilha do `ON UPDATE CURRENT_TIMESTAMP` (item 147), com `explicit_defaults_for_timestamp` ligado e
 * desligado.
 *
 * **Sem `DatabaseTransactions`, de propósito:** o teste derruba e recria a tabela (DDL fecha qualquer
 * transação no MySQL). Ela só tem linhas deste teste, e o `finally` a recria limpa.
 */
class QuotaPrepaymentMigrationTest extends TestCase
{
    private const FILE = '2026_11_29_000000_create_ex_quota_prepayments_table.php';

    private const BATCH_FILE = '2026_12_22_000000_add_batch_id_to_ex_quota_prepayments_table.php';

    private function migration(): Migration
    {
        return require database_path('migrations/'.self::FILE);
    }

    /**
     * Recria a tabela como o deploy a deixa: a migration de criação e as que a alteram depois (`batch_id`, da
     * feature 20261222-quitacao-antecipada-despesa-parcelada). Sem as seguintes, este teste deixaria o banco
     * sem as colunas novas para os demais testes.
     */
    private function recreate(Migration $migration): void
    {
        $migration->up();
        (require database_path('migrations/'.self::BATCH_FILE))->up();
    }

    private function createStatement(): string
    {
        return (string) (array_values((array) DB::selectOne('SHOW CREATE TABLE ex_quota_prepayments'))[1] ?? '');
    }

    private function explicitDefaults(): int
    {
        return (int) DB::selectOne('SELECT @@SESSION.explicit_defaults_for_timestamp AS v')->v;
    }

    private function setExplicitDefaults(int $value): void
    {
        DB::statement('SET SESSION explicit_defaults_for_timestamp = '.$value);
    }

    // --- a estrutura -------------------------------------------------------

    public function test_the_table_has_the_planned_columns(): void
    {
        $this->assertTrue(Schema::hasTable('ex_quota_prepayments'));
        $this->assertTrue(Schema::hasColumns('ex_quota_prepayments', [
            'id', 'group_id', 'quota_id', 'expense_id', 'user_id', 'creditor_id', 'sent_by', 'cycle_start',
            'amount', 'proof_path', 'note', 'sent_at', 'accepted_at', 'refused_at', 'withdrawn_at',
            'refusal_reason', 'created_at', 'updated_at',
        ]));
        $this->assertFalse(Schema::hasColumn('ex_quota_prepayments', 'status'), 'o estado é derivado, sem coluna');
    }

    public function test_the_quota_and_user_pair_is_unique_and_the_group_cycle_index_exists(): void
    {
        $indexes = collect(Schema::getIndexes('ex_quota_prepayments'))->keyBy('name');

        $this->assertTrue($indexes->has('quota_prepayments_quota_user_unique'));
        $this->assertTrue($indexes['quota_prepayments_quota_user_unique']['unique']);
        $this->assertSame(['quota_id', 'user_id'], $indexes['quota_prepayments_quota_user_unique']['columns']);

        $this->assertTrue($indexes->has('quota_prepayments_group_cycle_index'));
        $this->assertSame(['group_id', 'cycle_start'], $indexes['quota_prepayments_group_cycle_index']['columns']);
    }

    public function test_the_foreign_keys_cascade_and_every_date_column_is_nullable(): void
    {
        $sql = $this->createStatement();

        foreach (['group_id' => 'ex_groups', 'quota_id' => 'ex_quotas', 'expense_id' => 'ex_expenses', 'user_id' => 'ex_users', 'creditor_id' => 'ex_users', 'sent_by' => 'ex_users'] as $column => $parent) {
            $this->assertMatchesRegularExpression('/FOREIGN KEY \(`'.$column.'`\) REFERENCES `'.$parent.'` \(`id`\) ON DELETE CASCADE/', $sql, $column);
        }

        foreach (['sent_at', 'accepted_at', 'refused_at', 'withdrawn_at'] as $column) {
            $this->assertMatchesRegularExpression('/`'.$column.'` timestamp NULL DEFAULT NULL\b/', $sql, $column);
        }
    }

    // --- a armadilha do ON UPDATE ------------------------------------------

    public function test_the_migration_goes_down_and_up(): void
    {
        $migration = $this->migration();

        try {
            $migration->down();
            $this->assertFalse(Schema::hasTable('ex_quota_prepayments'));

            $this->recreate($migration);
            $this->assertTrue(Schema::hasTable('ex_quota_prepayments'));
        } finally {
            Schema::hasTable('ex_quota_prepayments') || $this->recreate($migration);
        }
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function timestampSettings(): array
    {
        return [
            'explicit_defaults_for_timestamp ligado' => [1],
            'explicit_defaults_for_timestamp desligado' => [0],
        ];
    }

    /**
     * @dataProvider timestampSettings
     */
    public function test_no_column_gets_on_update_current_timestamp_and_sent_at_survives_an_update(int $setting): void
    {
        $original = $this->explicitDefaults();
        $migration = $this->migration();

        try {
            $this->setExplicitDefaults($setting);
            $migration->down();
            $this->recreate($migration);
            $this->assertSame($setting, $this->explicitDefaults());

            $this->assertStringNotContainsString('ON UPDATE', $this->createStatement());

            // Linha crua, sem as chaves estrangeiras (o teste não monta a cadeia de grupo e despesa).
            DB::statement('SET FOREIGN_KEY_CHECKS = 0');
            DB::table('ex_quota_prepayments')->insert([
                'group_id' => 1, 'quota_id' => 1, 'expense_id' => 1, 'user_id' => 1, 'creditor_id' => 2, 'sent_by' => 1,
                'cycle_start' => '2026-08-01', 'amount' => 50, 'proof_path' => 'x.jpg',
                'sent_at' => '2026-08-12 09:30:00',
            ]);
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');

            DB::table('ex_quota_prepayments')->where('quota_id', 1)->update(['accepted_at' => '2026-08-13 10:00:00']);

            $this->assertSame(
                '2026-08-12 09:30:00',
                (string) DB::table('ex_quota_prepayments')->where('quota_id', 1)->value('sent_at')
            );
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
            $this->setExplicitDefaults($original);
            $migration->down();
            $this->recreate($migration);
        }
    }
}
