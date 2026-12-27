<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O mesmo atendimento (ou reunião) pode ter mais de uma gravação: parar e pedir de novo.
 * "gravacoes" guarda em que parte (arquivo numerado) cada uma começa; vazio = uma só, desde a parte 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['video_salas', 'reunioes'] as $tabela) {
            Schema::table($tabela, function (Blueprint $t) {
                $t->json('gravacoes')->nullable()->after('gravacao_partes');
                $t->timestamp('gravacao_parada_em')->nullable()->after('gravacoes'); // o trecho final ainda chega logo depois
            });
        }
        // Quem pediu é quem grava: com dois organizadores na sala, os trechos dos dois se misturavam
        Schema::table('reunioes', fn (Blueprint $t) => $t->foreignId('gravacao_por')->nullable()->after('gravacao_parada_em')->constrained('users')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('reunioes', fn (Blueprint $t) => $t->dropConstrainedForeignId('gravacao_por'));
        foreach (['video_salas', 'reunioes'] as $tabela) {
            Schema::table($tabela, fn (Blueprint $t) => $t->dropColumn(['gravacoes', 'gravacao_parada_em']));
        }
    }
};
