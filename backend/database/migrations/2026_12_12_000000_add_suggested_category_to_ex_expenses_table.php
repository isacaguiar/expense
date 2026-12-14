<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Categoria sugerida da despesa (feature 20261211-categoria-sugerida-da-despesa, plan §1): a chave de
     * `SpendingCategory` que quem lança a despesa propõe aos participantes. É um dado **compartilhado da
     * despesa** (a categoria de cada pessoa continua em `ex_expense_classifications` e vence a sugerida).
     * Nula = sem sugestão, o que já vale para todas as despesas de hoje: nenhuma linha existente é tocada
     * (D2, sem backfill). Sem índice: a coluna só é lida junto com a despesa. `string(20)` e não enum,
     * como as outras colunas de categoria, porque a lista é fixa em código.
     */
    public function up(): void
    {
        Schema::table('ex_expenses', function (Blueprint $table) {
            $table->string('suggested_category', 20)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * Desfaz só o que esta migration criou.
     */
    public function down(): void
    {
        Schema::table('ex_expenses', function (Blueprint $table) {
            $table->dropColumn('suggested_category');
        });
    }
};
