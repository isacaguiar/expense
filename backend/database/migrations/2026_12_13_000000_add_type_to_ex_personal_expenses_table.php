<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tipo do lançamento privado de "Meus gastos" (feature 20261213-meus-gastos-tipo-de-despesa, plan §1):
     * os mesmos valores de `ex_expenses.expense_type` (`IN_CASH`, `IN_INSTALLMENTS`, `FIXED`). `date` passa a
     * ser a data da 1ª ocorrência e `amount` o valor da ocorrência (À Vista e Fixa) ou o total (Parcelada); as
     * ocorrências de cada mês são calculadas na leitura, não gravadas.
     *
     * Só colunas com default ou nulas: as linhas existentes valem como À Vista (uma parcela, sem fim de
     * recorrência), sem backfill. `recurrence_ends_at` é o dia 1º do mês a partir do qual a Fixa deixa de
     * aparecer.
     */
    public function up(): void
    {
        Schema::table('ex_personal_expenses', function (Blueprint $table) {
            $table->string('expense_type', 20)->default('IN_CASH')->after('amount');
            $table->unsignedSmallInteger('installments')->default(1)->after('expense_type');
            $table->date('recurrence_ends_at')->nullable()->after('installments');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ex_personal_expenses', function (Blueprint $table) {
            $table->dropColumn(['expense_type', 'installments', 'recurrence_ends_at']);
        });
    }
};
