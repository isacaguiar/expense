<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Lançamentos privados de "Meus gastos" (feature 20261206-controle-de-gastos-pessoais, plan §3.1): um
     * gasto do próprio usuário, sem grupo. Só o titular lê e altera. A exclusão pelo usuário é lógica
     * (`deleted`, como `ex_expenses`); a remoção física só vem da exclusão de conta
     * (`PersonalSpendingPurger`), com a cascata em `ex_users` como rede de segurança.
     *
     * `category` é nula para "Sem categoria"; as chaves válidas vivem em `App\Support\SpendingCategory`,
     * não em uma tabela. As colunas de data são nulas, de propósito, para fugir da armadilha do backlog 147
     * (`timestamp NOT NULL` com `ON UPDATE CURRENT_TIMESTAMP`); `timestamps()` já as cria nulas. O índice
     * tem nome explícito, porque o gerado com o prefixo `ex_` passaria de 64 caracteres.
     */
    public function up(): void
    {
        Schema::create('ex_personal_expenses', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('id')->on('ex_users')->onDelete('cascade');

            $table->string('description', 120);
            $table->date('date');
            $table->decimal('amount', 10, 2);
            $table->string('category', 20)->nullable();
            $table->boolean('deleted')->default(false);

            $table->timestamps();

            // A consulta do mês filtra por titular e por intervalo de data.
            $table->index(['user_id', 'date'], 'personal_expenses_user_date_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ex_personal_expenses');
    }
};
