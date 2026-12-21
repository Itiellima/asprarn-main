<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Ações sensíveis que esperam a autorização do presidente (a "senha master").
 * Ex.: mudar perfis de um usuário, apagar usuário, apagar associado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aprovacoes', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 50);
            $table->string('alvo_tipo', 80)->nullable();
            $table->unsignedBigInteger('alvo_id')->nullable();
            $table->string('descricao');
            $table->json('dados')->nullable();
            $table->string('status', 20)->default('pendente'); // pendente | aprovada | recusada | cancelada | falhou
            $table->foreignId('solicitado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->text('justificativa')->nullable();
            $table->foreignId('decidido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decidido_em')->nullable();
            $table->text('motivo_decisao')->nullable();
            $table->text('erro')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        // Perfil do presidente (quem autoriza as ações sensíveis)
        Role::firstOrCreate(['name' => 'presidente', 'guard_name' => 'web']);
    }

    public function down(): void
    {
        Schema::dropIfExists('aprovacoes');
    }
};
