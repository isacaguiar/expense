<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Quitação antecipada (feature 20261222-quitacao-antecipada-despesa-parcelada, plan §1): a quitação é um
     * lote de adiantamentos, uma linha por parcela em aberto, todas com o mesmo `batch_id`. Nulo no
     * adiantamento avulso da 075. `char(36)` (UUID), não `timestamp`: a armadilha do `ON UPDATE
     * CURRENT_TIMESTAMP` (item 147) não se aplica. O índice tem nome explícito (o gerado passaria de 64
     * caracteres com o prefixo `ex_`).
     */
    public function up(): void
    {
        Schema::table('ex_quota_prepayments', function (Blueprint $table) {
            $table->char('batch_id', 36)->nullable()->after('expense_id');
            $table->index('batch_id', 'quota_prepayments_batch_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ex_quota_prepayments', function (Blueprint $table) {
            $table->dropIndex('quota_prepayments_batch_index');
            $table->dropColumn('batch_id');
        });
    }
};
