<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Eleições oficiais com voto secreto.
 *
 * O segredo do voto vem da separação em duas tabelas:
 *   eleicao_eleitores -> QUEM pode votar e QUANDO votou (sem dizer em quem)
 *   eleicao_votos     -> EM QUEM votaram (sem associado, sem usuário e sem horário)
 * Não existe coluna que ligue uma à outra. Não acrescente associado_id, user_id
 * ou timestamps em eleicao_votos: isso quebraria o voto secreto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eleicoes', function (Blueprint $table) {
            $table->id();
            $table->string('titulo');
            $table->string('cargo')->default('Presidente');
            $table->text('descricao')->nullable();
            $table->dateTime('inicio');
            $table->dateTime('fim');
            // rascunho -> aberta -> apurada; aberta ou apurada -> cancelada
            $table->string('status', 20)->default('rascunho');
            $table->dateTime('aberta_em')->nullable();
            $table->dateTime('apurada_em')->nullable();
            // Cancelamento: nada é apagado, só muda o status e fica o motivo
            $table->dateTime('cancelada_em')->nullable();
            $table->foreignId('cancelada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->text('motivo_cancelamento')->nullable();
            // Resultado congelado na apuração e o código de verificação (SHA-256) da ata
            $table->json('resultado')->nullable();
            $table->string('hash_apuracao', 64)->nullable();
            $table->foreignId('criada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Situações que dão direito a voto nesta eleição
        Schema::create('eleicao_situacao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eleicao_id')->constrained('eleicoes')->cascadeOnDelete();
            $table->foreignId('situacao_id')->constrained('situacoes')->cascadeOnDelete();
            $table->unique(['eleicao_id', 'situacao_id']);
        });

        Schema::create('eleicao_candidatos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eleicao_id')->constrained('eleicoes')->cascadeOnDelete();
            $table->string('nome');
            $table->timestamps();
        });

        // Lista de eleitores congelada na abertura da eleição
        Schema::create('eleicao_eleitores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eleicao_id')->constrained('eleicoes')->cascadeOnDelete();
            // Se o cadastro do associado for excluído, a linha fica (com o nome guardado abaixo):
            // a contagem "eleitores x votos" da eleição não pode mudar depois
            $table->foreignId('associado_id')->nullable()->constrained('associados')->nullOnDelete();
            // Nome guardado na abertura: a ata continua igual mesmo se o cadastro mudar
            $table->string('nome');
            $table->dateTime('votou_em')->nullable();
            // Impede que o mesmo associado entre duas vezes na lista
            $table->unique(['eleicao_id', 'associado_id']);
        });

        // A urna: id aleatório (UUID v4) e nenhum horário, para não dar para casar
        // a ordem dos votos com a ordem em que os eleitores votaram
        Schema::create('eleicao_votos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('eleicao_id')->constrained('eleicoes')->cascadeOnDelete();
            $table->foreignId('candidato_id')->constrained('eleicao_candidatos')->restrictOnDelete();
        });

        // Registro das ações administrativas (criar, editar, abrir, apurar). Nunca guarda votos.
        Schema::create('eleicao_registros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eleicao_id')->constrained('eleicoes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('acao', 50);
            $table->text('detalhes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eleicao_registros');
        Schema::dropIfExists('eleicao_votos');
        Schema::dropIfExists('eleicao_eleitores');
        Schema::dropIfExists('eleicao_candidatos');
        Schema::dropIfExists('eleicao_situacao');
        Schema::dropIfExists('eleicoes');
    }
};
