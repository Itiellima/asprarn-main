<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Atendimentos de associados (ou dependentes) com advogados.
 * Assunto e resumo são informação jurídica: o resumo só aparece para admin e moderador.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advogados', function (Blueprint $table) {
            $table->id();
            $table->string('nome');
            $table->string('oab', 30)->nullable();
            $table->string('telefone', 20)->nullable();
            $table->string('email')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('atendimentos', function (Blueprint $table) {
            $table->id();
            // Sempre o titular, mesmo quando o atendido é um dependente
            $table->foreignId('associado_id')->constrained('associados')->cascadeOnDelete();
            $table->string('dependente_nome')->nullable();
            $table->string('dependente_parentesco', 50)->nullable();
            // Advogado com atendimento não é excluído, só desativado
            $table->foreignId('advogado_id')->constrained('advogados')->restrictOnDelete();
            $table->dateTime('data_hora');
            $table->string('modalidade', 20)->default('presencial'); // presencial | online
            $table->string('local')->nullable();
            $table->string('link', 500)->nullable();
            $table->text('assunto');
            $table->string('status', 20)->default('aberto'); // aberto | concluido | faltou | cancelado
            $table->text('resumo')->nullable();
            $table->text('motivo_cancelamento')->nullable();
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('fechado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('fechado_em')->nullable();
            $table->timestamps();

            // Agenda por advogado e por data, e atendimentos de um associado
            $table->index(['advogado_id', 'data_hora']);
            $table->index(['status', 'data_hora']);
        });

        Schema::create('atendimento_remarcacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('atendimento_id')->constrained('atendimentos')->cascadeOnDelete();
            $table->dateTime('data_hora_anterior');
            $table->dateTime('data_hora_nova');
            $table->foreignId('advogado_anterior_id')->nullable()->constrained('advogados')->nullOnDelete();
            $table->foreignId('advogado_novo_id')->nullable()->constrained('advogados')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('atendimento_remarcacoes');
        Schema::dropIfExists('atendimentos');
        Schema::dropIfExists('advogados');
    }
};
