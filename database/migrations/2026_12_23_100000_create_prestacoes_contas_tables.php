<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Prestação de contas mensal ao Conselho Fiscal.
 *
 * A tesouraria prepara o mês (o sistema tira uma "fotografia" dos números e guarda o código
 * de conferência), envia ao Conselho, os conselheiros pedem esclarecimentos, votam e assinam.
 * Enviado o mês, os lançamentos dele ficam travados.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('prestacoes_contas')) Schema::create('prestacoes_contas', function (Blueprint $table) {
            $table->id();
            $table->date('competencia'); // primeiro dia do mês
            $table->string('status', 30)->default('rascunho');
            // rascunho | em_analise | aprovada | aprovada_ressalvas | reprovada
            $table->json('resumo'); // a "fotografia" do mês (saldos, receitas e despesas por categoria)
            $table->string('hash_resumo', 64);
            $table->decimal('saldo_inicial', 12, 2)->default(0);
            $table->decimal('receitas', 12, 2)->default(0);
            $table->decimal('despesas', 12, 2)->default(0);
            $table->decimal('saldo_final', 12, 2)->default(0);
            $table->text('nota_tesouraria')->nullable();
            $table->unsignedSmallInteger('qtd_conselheiros')->default(0); // quórum na hora do envio
            $table->foreignId('preparado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('enviado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('enviado_em')->nullable();
            $table->timestamp('concluido_em')->nullable();
            $table->timestamps();

            $table->unique('competencia');
        });

        if (!Schema::hasTable('prestacao_assinaturas')) Schema::create('prestacao_assinaturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prestacao_id')->constrained('prestacoes_contas')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nome'); // guardado na hora: a assinatura continua legível
            $table->string('papel', 40)->default('conselheiro'); // conselheiro | presidente | tesoureiro
            $table->string('voto', 30)->nullable(); // aprovo | aprovo_ressalvas | reprovo (só conselheiros)
            $table->text('parecer')->nullable();
            $table->string('hash_resumo', 64); // o que foi assinado
            $table->string('codigo', 20)->unique(); // código de verificação da assinatura
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('assinado_em')->useCurrent();
            $table->timestamp('invalidada_em')->nullable(); // prestação reaberta para correção
            $table->timestamps();
        });

        if (!Schema::hasTable('prestacao_esclarecimentos')) Schema::create('prestacao_esclarecimentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prestacao_id')->constrained('prestacoes_contas')->cascadeOnDelete();
            $table->foreignId('perguntado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->text('pergunta');
            $table->foreignId('respondido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resposta')->nullable();
            $table->timestamp('respondido_em')->nullable();
            $table->timestamps();
        });

        Role::firstOrCreate(['name' => 'conselho_fiscal', 'guard_name' => 'web']);
    }

    public function down(): void
    {
        Schema::dropIfExists('prestacao_esclarecimentos');
        Schema::dropIfExists('prestacao_assinaturas');
        Schema::dropIfExists('prestacoes_contas');
    }
};
