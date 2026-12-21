<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Auditoria: quem fez o quê, quando, de onde, com o valor de antes e o de depois.
 * Acessos: cada entrada no sistema, com a hora de saída e quanto tempo durou.
 *
 * Os registros nunca são alterados nem apagados pelo sistema (o model bloqueia).
 */
return new class extends Migration
{
    public function up(): void
    {
        // As verificações deixam a migration rodar de novo se tiver parado no meio
        if (!Schema::hasTable('auditorias')) Schema::create('auditorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // Nome guardado na hora: o registro continua legível mesmo se o usuário for apagado
            $table->string('user_nome')->nullable();
            $table->foreignId('regional_id')->nullable()->constrained('regionais')->nullOnDelete();
            $table->string('evento', 30); // criado | alterado | excluido | login | logout | login_falhou | ...
            $table->string('recurso_tipo', 80)->nullable();
            $table->unsignedBigInteger('recurso_id')->nullable();
            $table->string('recurso_descricao')->nullable();
            $table->json('antes')->nullable();
            $table->json('depois')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('metodo', 10)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['recurso_tipo', 'recurso_id']);
            $table->index(['evento', 'created_at']);
        });

        if (!Schema::hasTable('sessoes_acesso')) Schema::create('sessoes_acesso', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('session_id', 100)->nullable()->index();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('entrou_em')->useCurrent();
            $table->timestamp('ultima_atividade_em')->useCurrent();
            $table->timestamp('saiu_em')->nullable();
            $table->string('motivo_saida', 20)->nullable(); // logout | expirou
            $table->unsignedInteger('paginas')->default(0);

            $table->index(['user_id', 'entrou_em']);
            $table->index(['entrou_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessoes_acesso');
        Schema::dropIfExists('auditorias');
    }
};
