<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Categoria privada que um usuário dá a uma despesa de grupo (feature
     * 20261206-controle-de-gastos-pessoais, plan §3.1, D5). Mora numa tabela própria, e não na
     * `ex_expenses_payers`, porque a de participantes é compartilhada e a escolha é só do titular: duas
     * pessoas classificam a mesma despesa de formas diferentes e a despesa não muda. **Uma linha por
     * usuário e despesa** (índice único); vale para todas as parcelas e ocorrências dela.
     *
     * A cascata em `ex_expenses` cobre a exclusão física do grupo sem histórico (`GroupController::destroy`),
     * e a de `ex_users`, a exclusão de conta. Os índices têm nome explícito, porque o gerado com o prefixo
     * `ex_` passaria de 64 caracteres.
     */
    public function up(): void
    {
        Schema::create('ex_expense_classifications', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('id')->on('ex_users')->onDelete('cascade');

            $table->unsignedBigInteger('expense_id');
            $table->foreign('expense_id')->references('id')->on('ex_expenses')->onDelete('cascade');

            $table->string('category', 20);

            $table->timestamps();

            $table->unique(['user_id', 'expense_id'], 'expense_classifications_user_expense_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ex_expense_classifications');
    }
};
