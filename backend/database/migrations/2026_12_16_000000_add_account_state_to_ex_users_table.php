<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Estado da conta (feature 20261116-exclusao-de-conta, plan §1): `deactivated_at` (desativada, reversível),
     * `anonymized_at` (excluída: a linha fica, sem dado pessoal) e `sessions_valid_after` (instante da última
     * reativação: o token emitido antes dele não vale mais). Só colunas nulas, sem índice: nenhuma consulta
     * filtra por elas em massa, só a leitura do usuário já carregado. Contas existentes ficam ativas (nulo).
     */
    public function up(): void
    {
        Schema::table('ex_users', function (Blueprint $table) {
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamp('anonymized_at')->nullable();
            $table->timestamp('sessions_valid_after')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ex_users', function (Blueprint $table) {
            $table->dropColumn(['deactivated_at', 'anonymized_at', 'sessions_valid_after']);
        });
    }
};
