<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Loja da ASPRA: brindes e artigos (faca personalizada, aparelho telefônico...), com estoque,
 * venda no balcão (associado ou outro comprador) e pela Minha Página, e cartão parcelado.
 * A venda gera uma cobrança (Asaas/n8n/manual) com o número de parcelas; ao pagar, a venda fica paga.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loja_produtos', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 150);
            $t->text('descricao')->nullable();
            $t->string('categoria', 60)->nullable();          // ex.: Brindes, Cutelaria, Eletrônicos
            $t->decimal('preco', 10, 2);                       // preço para associado
            $t->decimal('preco_publico', 10, 2)->nullable();   // para quem não é associado (vazio = mesmo preço)
            $t->integer('estoque')->nullable();                // vazio = sem controle (ex.: sob encomenda)
            $t->unsignedTinyInteger('parcelas_max')->default(1); // no cartão
            $t->decimal('parcela_minima', 10, 2)->default(0);  // valor mínimo de cada parcela
            $t->boolean('na_loja')->default(true);             // aparece na Minha Página para o associado comprar
            $t->boolean('sob_encomenda')->default(false);
            $t->string('foto', 255)->nullable();
            $t->boolean('ativo')->default(true);
            $t->timestamps();
        });

        Schema::create('loja_vendas', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('ano');
            $t->unsignedInteger('sequencial');
            $t->string('numero', 20)->unique();                // VEN-000001/2027
            $t->foreignId('associado_id')->nullable()->index();
            $t->string('comprador_nome', 150)->nullable();     // quando não é associado
            $t->string('comprador_cpf', 11)->nullable();
            $t->string('comprador_telefone', 30)->nullable();
            $t->decimal('total', 10, 2);
            $t->string('forma', 20);                           // pix | boleto | cartao | transferencia | dinheiro | maquininha
            $t->unsignedTinyInteger('parcelas')->default(1);
            $t->string('status', 15)->default('pendente')->index(); // pendente | paga | cancelada
            $t->string('origem', 10)->default('balcao');       // balcao | loja (Minha Página)
            $t->foreignId('cobranca_id')->nullable()->index();
            $t->timestamp('paga_em')->nullable();
            $t->timestamp('entregue_em')->nullable();
            $t->foreignId('entregue_por')->nullable();
            $t->foreignId('vendido_por')->nullable();
            $t->foreignId('cancelada_por')->nullable();
            $t->string('motivo_cancelamento', 300)->nullable();
            $t->string('observacao', 500)->nullable();
            $t->timestamps();
            $t->unique(['ano', 'sequencial']);
        });

        Schema::create('loja_venda_itens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('venda_id')->constrained('loja_vendas')->cascadeOnDelete();
            $t->foreignId('produto_id')->nullable()->constrained('loja_produtos')->nullOnDelete();
            $t->string('descricao', 200);
            $t->unsignedInteger('quantidade');
            $t->decimal('preco_unitario', 10, 2);
            $t->decimal('subtotal', 10, 2);
            $t->string('personalizacao', 200)->nullable();     // ex.: nome gravado na faca
        });

        Schema::table('cobrancas', function (Blueprint $t) {
            $t->unsignedTinyInteger('parcelas')->default(1);
            $t->foreignId('venda_id')->nullable()->index();
        });

        if (!DB::table('cobranca_tipos')->where('nome', 'Venda da loja')->exists()) {
            DB::table('cobranca_tipos')->insert(['nome' => 'Venda da loja', 'descricao' => 'Brindes e artigos vendidos pela ASPRA',
                'valor' => 0, 'recorrencia' => 'unica', 'gera_mensalidade' => false, 'dia_vencimento' => 10,
                'formas' => json_encode(['pix', 'boleto', 'cartao', 'transferencia']), 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('cobrancas', fn (Blueprint $t) => $t->dropColumn(['parcelas', 'venda_id']));
        Schema::dropIfExists('loja_venda_itens');
        Schema::dropIfExists('loja_vendas');
        Schema::dropIfExists('loja_produtos');
        DB::table('cobranca_tipos')->where('nome', 'Venda da loja')->delete();
    }
};
