<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adiantamento de parcela (feature 20261129-adiantamento-de-parcela, plan §1): o devedor paga, antes
     * de o ciclo fechar, a própria parte de uma parcela que o credor já marcou como paga, e o credor
     * aceita. **Uma linha por parcela e participante** (índice único): reenviar reaproveita a linha.
     * Retirar grava `withdrawn_at`; **não há hard delete**. O estado é derivado das colunas de decisão
     * (`QuotaPrepayment::status()`), sem coluna `status`.
     *
     * Todas as colunas de data são **nulas**, de propósito: com `explicit_defaults_for_timestamp`
     * desligado (o que pode ser o caso em produção), a primeira coluna `timestamp NOT NULL` ganha
     * `ON UPDATE CURRENT_TIMESTAMP`, a armadilha do backlog 147. `sent_at` é sempre gravado pelo código e
     * a decisão usa um `UPDATE` que não o lista. Os índices têm nome explícito (os gerados passariam de
     * 64 caracteres com o prefixo `ex_`).
     */
    public function up(): void
    {
        Schema::create('ex_quota_prepayments', function (Blueprint $table) {
            $table->id();

            // Filtro e autorização.
            $table->unsignedBigInteger('group_id');
            $table->foreign('group_id')->references('id')->on('ex_groups')->onDelete('cascade');

            // A parcela (âncora das travas) e a despesa dela (busca por despesa sem juntar).
            $table->unsignedBigInteger('quota_id');
            $table->foreign('quota_id')->references('id')->on('ex_quotas')->onDelete('cascade');

            $table->unsignedBigInteger('expense_id');
            $table->foreign('expense_id')->references('id')->on('ex_expenses')->onDelete('cascade');

            // O devedor, de quem é a parte.
            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('id')->on('ex_users')->onDelete('cascade');

            // Quem decide: `expense.user_payer_id` no envio.
            $table->unsignedBigInteger('creditor_id');
            $table->foreign('creditor_id')->references('id')->on('ex_users')->onDelete('cascade');

            // Quem enviou: o devedor ou quem paga por ele. Sempre preenchido.
            $table->unsignedBigInteger('sent_by');
            $table->foreign('sent_by')->references('id')->on('ex_users')->onDelete('cascade');

            // O ciclo da parcela, gravado no envio (a parcela paga não muda de data).
            $table->date('cycle_start');

            // A parte arredondada a 2 casas (D8).
            $table->decimal('amount', 10, 2);

            $table->string('proof_path');
            $table->text('note')->nullable();

            $table->timestamp('sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('refused_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('refusal_reason', 500)->nullable();

            $table->timestamps();

            // Um registro por parcela e participante (R3).
            $table->unique(['quota_id', 'user_id'], 'quota_prepayments_quota_user_unique');
            $table->index(['group_id', 'cycle_start'], 'quota_prepayments_group_cycle_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ex_quota_prepayments');
    }
};
