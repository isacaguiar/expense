<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * "Mostrar meu Pix e WhatsApp aos membros dos meus grupos" (feature 20261212-privacidade-do-pix-e-whatsapp-aos-membros).
     * O padrão é Sim, e é o padrão do banco que cobre as contas que já existem: sem backfill e sem tela de consentimento.
     * Aditiva (Constitution §4.2): coluna nova com valor padrão, nada existente muda.
     */
    public function up(): void
    {
        Schema::table('ex_users', function (Blueprint $table) {
            $table->boolean('share_contact')->default(true)->after('notify_whatsapp');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ex_users', function (Blueprint $table) {
            $table->dropColumn('share_contact');
        });
    }
};
