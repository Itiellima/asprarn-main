<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recados da equipe (27/12/2026): conversa rápida entre a equipe dentro do sistema, no lugar dos grupos de celular.
 * Conversa direta (duas pessoas), grupo do setor (membros do setor no Protocolo) e grupos criados pela Presidência.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recado_conversas', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 10)->index();                         // direta | setor | grupo
            $t->string('nome', 120)->nullable();
            $t->foreignId('unidade_id')->nullable()->unique()->constrained('protocolo_unidades')->cascadeOnDelete();
            $t->string('chave_direta', 40)->nullable()->unique();   // "menorId-maiorId" na conversa direta
            $t->foreignId('criada_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('ultima_em')->nullable()->index();
            $t->timestamps();
        });
        Schema::create('recado_membros', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversa_id')->constrained('recado_conversas')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedBigInteger('lido_ate')->default(0);          // id da última mensagem lida
            $t->boolean('silenciada')->default(false);              // não manda aviso no celular
            $t->boolean('administra')->default(false);              // pode incluir e retirar pessoas do grupo
            $t->timestamps();
            $t->unique(['conversa_id', 'user_id']);
        });
        Schema::create('recado_mensagens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversa_id')->constrained('recado_conversas')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('texto')->nullable();
            $t->boolean('importante')->default(false);
            $t->string('anexo_caminho')->nullable();
            $t->string('anexo_nome', 200)->nullable();
            $t->string('anexo_tipo', 100)->nullable();
            $t->unsignedInteger('anexo_bytes')->nullable();
            $t->timestamp('apagada_em')->nullable();
            $t->timestamps();
            $t->index(['conversa_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recado_mensagens');
        Schema::dropIfExists('recado_membros');
        Schema::dropIfExists('recado_conversas');
    }
};
