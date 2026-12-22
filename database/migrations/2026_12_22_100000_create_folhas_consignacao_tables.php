<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Folha de consignações que o Governo do RN envia todo mês (sistema Consig).
 *
 * Folha: uma competência importada (mês de referência), com os totais.
 * Itens: cada desconto da planilha detalhada, ligado ao associado pelo CPF.
 * Secretarias: o resumo por secretaria, com a retenção (coluna FUNDEB) e o líquido.
 */
return new class extends Migration
{
    public function up(): void
    {
        // As verificações deixam a migration rodar de novo se tiver parado no meio
        if (!Schema::hasTable('folhas_consignacao')) Schema::create('folhas_consignacao', function (Blueprint $table) {
            $table->id();
            $table->date('competencia'); // primeiro dia do mês de referência
            $table->string('status', 20)->default('conferencia'); // conferencia | confirmada | cancelada
            $table->string('arquivo_nome')->nullable();
            $table->string('arquivo_hash', 64)->nullable();
            $table->string('resumo_nome')->nullable();
            $table->unsignedInteger('qtd_descontos')->default(0);
            $table->unsignedInteger('qtd_cpfs')->default(0);
            $table->decimal('valor_bruto', 12, 2)->default(0);
            $table->decimal('valor_retencao', 12, 2)->nullable();
            $table->decimal('valor_liquido', 12, 2)->nullable();
            $table->date('data_credito')->nullable();
            $table->foreignId('conta_id')->nullable()->constrained('financeiro_contas_bancarias')->nullOnDelete();
            $table->text('observacao')->nullable();
            $table->foreignId('importado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('confirmado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmado_em')->nullable();
            $table->timestamps();

            $table->index(['competencia', 'status']);
        });

        if (!Schema::hasTable('folha_consignacao_itens')) Schema::create('folha_consignacao_itens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('folha_id')->constrained('folhas_consignacao')->cascadeOnDelete();
            $table->foreignId('associado_id')->nullable()->constrained('associados')->nullOnDelete();
            $table->string('nome');
            $table->string('cpf', 11)->index();
            $table->string('matricula', 30)->nullable();
            $table->string('vinculo', 10)->nullable();
            $table->string('pensao', 10)->nullable();
            $table->string('situacao_folha', 40)->nullable(); // ATIVO | PENSIONISTA ...
            $table->string('secretaria')->nullable();
            $table->string('empresa')->nullable();
            $table->string('especie', 60)->nullable(); // MENSALIDADE | BENEFICIOS ...
            $table->decimal('valor', 10, 2);
            $table->string('numfolha', 10)->nullable();
            $table->string('tipofolha', 30)->nullable();
            $table->string('contrato', 60)->nullable();
            $table->foreignId('pagamento_id')->nullable()->constrained('pagamentos')->nullOnDelete();
            $table->timestamps();

            $table->index(['folha_id', 'associado_id']);
        });

        if (!Schema::hasTable('folha_consignacao_secretarias')) Schema::create('folha_consignacao_secretarias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('folha_id')->constrained('folhas_consignacao')->cascadeOnDelete();
            $table->string('secretaria');
            $table->string('empresa')->nullable();
            $table->string('numfolha', 10)->nullable();
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('retencao', 12, 2)->default(0);
            $table->decimal('liquido', 12, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('folha_consignacao_secretarias');
        Schema::dropIfExists('folha_consignacao_itens');
        Schema::dropIfExists('folhas_consignacao');
    }
};
