<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fila de avisos por WhatsApp ao associado interessado (o n8n busca e envia).
 * A mensagem nunca traz o conteúdo do processo: só o número e o que fazer.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('protocolo_notificacoes')) {
            return; // reexecutável
        }

        Schema::create('protocolo_notificacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('processo_id')->constrained('protocolo_processos')->cascadeOnDelete();
            $table->foreignId('associado_id')->constrained('associados')->cascadeOnDelete();
            $table->string('telefone', 30)->nullable();
            $table->text('mensagem');
            $table->timestamp('entregue_ao_n8n_em')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocolo_notificacoes');
    }
};
