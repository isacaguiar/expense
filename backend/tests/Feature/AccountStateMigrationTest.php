<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A migration de estado da conta (feature 20261116-exclusao-de-conta, TASK-872, plan §1): três `timestamp`
 * nulos em `ex_users`, sem índice, e o modelo as lê como data.
 */
class AccountStateMigrationTest extends TestCase
{
    use DatabaseTransactions;

    private const COLUMNS = ['deactivated_at', 'anonymized_at', 'sessions_valid_after'];

    public function test_the_three_columns_exist_as_nullable_timestamps(): void
    {
        foreach (self::COLUMNS as $column) {
            $this->assertTrue(Schema::hasColumn('ex_users', $column), $column);

            $info = DB::selectOne(
                'select data_type as data_type, is_nullable as is_nullable from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?',
                ['ex_users', $column]
            );
            $this->assertSame('timestamp', strtolower($info->data_type), $column);
            $this->assertSame('YES', $info->is_nullable, $column);
        }
    }

    public function test_the_columns_have_no_index(): void
    {
        $indexed = DB::select(
            'select column_name as column_name from information_schema.statistics where table_schema = database() and table_name = ? and column_name in (?, ?, ?)',
            ['ex_users', ...self::COLUMNS]
        );

        $this->assertSame([], $indexed);
    }

    public function test_a_new_user_starts_active_and_the_model_reads_the_dates(): void
    {
        $user = User::factory()->create();
        $fresh = User::find($user->id);

        $this->assertNull($fresh->deactivated_at);
        $this->assertNull($fresh->anonymized_at);
        $this->assertNull($fresh->sessions_valid_after);
        $this->assertTrue($fresh->receivesNotices());

        DB::table('ex_users')->where('id', $user->id)->update(['deactivated_at' => '2026-12-15 10:00:00']);
        $fresh = User::find($user->id);

        $this->assertTrue($fresh->isDeactivated());
        $this->assertSame('2026-12-15', $fresh->deactivated_at->toDateString());
    }
}
