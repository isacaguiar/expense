<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Categoria em branco de propósito (feature 20261211-categoria-sugerida-da-despesa, plan §1, D5): uma
     * linha de `ex_expense_classifications` com `category` nula significa "deixei esta despesa sem categoria,
     * mesmo havendo sugerida" e vence a `suggested_category` da despesa. Até aqui "sem classificação" era a
     * ausência de linha. É uma alteração de coluna, não um `create`: nenhuma linha existente muda (todas
     * têm categoria), só passa a ser permitido gravar nulo.
     */
    public function up(): void
    {
        Schema::table('ex_expense_classifications', function (Blueprint $table) {
            $table->string('category', 20)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * Só dá para voltar a `NOT NULL` sem as linhas em branco, então elas são apagadas antes: **o `down()`
     * perde a escolha "em branco de propósito"** (quem a fez volta a ver a sugerida, ou nada). As linhas
     * com categoria sobrevivem.
     */
    public function down(): void
    {
        DB::table('ex_expense_classifications')->whereNull('category')->delete();

        Schema::table('ex_expense_classifications', function (Blueprint $table) {
            $table->string('category', 20)->nullable(false)->change();
        });
    }
};
