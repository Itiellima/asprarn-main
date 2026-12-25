<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Financeiro (25/12/2026): formas de pagamento das contas e cartões de crédito com fatura.
 * - Formas de pagamento cadastráveis, as mesmas da planilha de controle da tesouraria (entradas e saídas).
 * - Cartão de crédito da ASPRA: final, dia de fechamento, vencimento, limite e a conta que paga a fatura.
 *   Cada compra (à vista ou parcelada) entra na fatura do mês certo; ao pagar a fatura, as despesas dela são pagas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financeiro_formas_pagamento', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 80);
            $t->string('codigo', 40)->unique();
            $t->string('uso', 10)->default('ambas'); // entrada | saida | ambas
            $t->boolean('ativo')->default(true);
            $t->unsignedSmallInteger('ordem')->default(100);
            $t->timestamps();
        });
        // Formas de pagamento do plano de contas da tesouraria (planilha de controle financeiro), editáveis
        // uso: entrada (receitas), saida (despesas) ou ambas
        $agora = now();
        $formas = [
            ['Pix - Mensalidade', 'pix_mensalidade', 'entrada'], ['Pix - Recebimento', 'pix_recebimento', 'entrada'],
            ['Mensalidade - Consignações', 'consignacao', 'entrada'], ['Pix - Pagamento', 'pix_pagamento', 'saida'],
            ['Boleto', 'boleto', 'ambas'], ['Dinheiro', 'dinheiro', 'ambas'], ['Cheque', 'cheque', 'ambas'], ['Ticket', 'ticket', 'saida'],
            ['Cartão de crédito', 'cartao_credito', 'ambas'], ['Cartão de débito', 'cartao_debito', 'entrada'],
            ['Cartão de débito VISA SICOOB', 'debito_visa_sicoob', 'saida'], ['Cartão de débito VISA BB', 'debito_visa_bb', 'saida'],
            ['Cartão de débito MASTER BB', 'debito_master_bb', 'saida'], ['Transferência', 'transferencia', 'ambas'],
            ['Débito em conta', 'debito_automatico', 'ambas'], ['Descontos', 'descontos', 'saida'], ['Outro', 'outro', 'ambas'],
        ];
        foreach ($formas as $i => [$nome, $codigo, $uso]) {
            DB::table('financeiro_formas_pagamento')->insert(['nome' => $nome, 'codigo' => $codigo, 'uso' => $uso, 'ordem' => ($i + 1) * 10, 'created_at' => $agora, 'updated_at' => $agora]);
        }

        Schema::create('financeiro_cartoes', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 120);                 // ex.: "Cartão BB – Tesouraria"
            $t->string('bandeira', 30)->nullable();
            $t->string('final', 4);                  // só os 4 últimos dígitos (nunca o número inteiro)
            $t->string('titular', 120)->nullable();
            $t->unsignedTinyInteger('dia_fechamento');
            $t->unsignedTinyInteger('dia_vencimento');
            $t->decimal('limite', 12, 2)->nullable();
            $t->foreignId('conta_pagamento_id')->nullable()->constrained('financeiro_contas_bancarias')->nullOnDelete();
            $t->boolean('ativo')->default(true);
            $t->timestamps();
        });

        Schema::create('financeiro_faturas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cartao_id')->constrained('financeiro_cartoes')->cascadeOnDelete();
            $t->date('fechamento');
            $t->date('vencimento');
            $t->string('status', 20)->default('aberta'); // aberta | paga
            $t->date('pago_em')->nullable();
            $t->foreignId('conta_id')->nullable()->constrained('financeiro_contas_bancarias')->nullOnDelete();
            $t->timestamps();
            $t->unique(['cartao_id', 'vencimento']);
        });

        Schema::table('financeiro_lancamentos', function (Blueprint $t) {
            $t->foreignId('forma_pagamento_id')->nullable()->after('conta_id')->constrained('financeiro_formas_pagamento')->nullOnDelete();
            $t->foreignId('cartao_id')->nullable()->after('forma_pagamento_id')->constrained('financeiro_cartoes')->nullOnDelete();
            $t->foreignId('fatura_id')->nullable()->after('cartao_id')->constrained('financeiro_faturas')->nullOnDelete();
            $t->string('compra_id', 36)->nullable()->after('fatura_id')->index(); // parcelas da mesma compra no cartão
            $t->unsignedSmallInteger('parcela')->nullable()->after('compra_id');
            $t->unsignedSmallInteger('parcelas')->nullable()->after('parcela');
        });
    }

    public function down(): void
    {
        Schema::table('financeiro_lancamentos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('fatura_id');
            $t->dropConstrainedForeignId('cartao_id');
            $t->dropConstrainedForeignId('forma_pagamento_id');
            $t->dropColumn(['compra_id', 'parcela', 'parcelas']);
        });
        Schema::dropIfExists('financeiro_faturas');
        Schema::dropIfExists('financeiro_cartoes');
        Schema::dropIfExists('financeiro_formas_pagamento');
    }
};
