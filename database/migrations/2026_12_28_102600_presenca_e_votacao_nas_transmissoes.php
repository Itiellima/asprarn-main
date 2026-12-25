<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Assembleias e reuniões por vídeo (25/12/2026):
 * - presença com aviso prévio ("ao ingressar, sua presença será registrada"), código de conferência e tempo de participação;
 * - votações durante a transmissão (nominal ou secreta), com código de conferência do voto;
 * - relatório final com código próprio; os códigos são conferidos numa página pública.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transmissao_presencas', function (Blueprint $t) {
            $t->string('codigo', 12)->nullable()->unique();   // código de conferência da presença
            $t->timestamp('ciente_em')->nullable();          // aceitou o aviso de registro da presença
            $t->unsignedInteger('minutos')->default(0);      // tempo de participação (aproximado, de minuto em minuto)
            $t->string('ip', 45)->nullable();
        });

        Schema::table('transmissoes', function (Blueprint $t) {
            $t->string('codigo_relatorio', 12)->nullable()->unique();
            $t->timestamp('relatorio_em')->nullable();
            $t->foreignId('relatorio_por')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('transmissao_votacoes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('transmissao_id')->constrained('transmissoes')->cascadeOnDelete();
            $t->string('pergunta', 500);
            $t->json('opcoes');
            $t->string('modo', 10)->default('nominal');      // nominal (registra o voto de cada um) | secreto (só que votou)
            $t->string('status', 10)->default('rascunho');   // rascunho | aberta | encerrada
            $t->timestamp('aberta_em')->nullable();
            $t->timestamp('encerrada_em')->nullable();
            $t->foreignId('criada_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('transmissao_votos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('votacao_id')->constrained('transmissao_votacoes')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('associado_id')->nullable();
            $t->string('opcao', 200)->nullable();            // só na votação nominal
            $t->string('codigo', 12)->unique();
            $t->timestamp('votado_em');
            $t->unique(['votacao_id', 'user_id']);
        });

        // Votação secreta: a urna guarda só as escolhas, sem dizer de quem
        Schema::create('transmissao_urna', function (Blueprint $t) {
            $t->id();
            $t->foreignId('votacao_id')->constrained('transmissao_votacoes')->cascadeOnDelete();
            $t->string('opcao', 200);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transmissao_urna');
        Schema::dropIfExists('transmissao_votos');
        Schema::dropIfExists('transmissao_votacoes');
        Schema::table('transmissoes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('relatorio_por');
            $t->dropColumn(['codigo_relatorio', 'relatorio_em']);
        });
        Schema::table('transmissao_presencas', fn (Blueprint $t) => $t->dropColumn(['codigo', 'ciente_em', 'minutos', 'ip']));
    }
};
