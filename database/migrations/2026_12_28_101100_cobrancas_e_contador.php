<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Financeiro (25/12/2026):
 * - cobranças aos associados (mensalidade social e outras), com tabela de preços editável e integração bancária
 *   (Pix e transferência sem contrato; boleto, Pix e cartão pelo Asaas; ou qualquer banco por meio do n8n);
 * - acesso do contador, só leitura, limitado às áreas escolhidas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cobranca_tipos', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 120);
            $t->string('descricao', 300)->nullable();
            $t->decimal('valor', 10, 2)->default(0);           // preço padrão (precificação)
            $t->string('recorrencia', 10)->default('mensal');   // mensal | unica
            $t->boolean('gera_mensalidade')->default(false);   // ao pagar, conta como mensalidade do mês
            $t->foreignId('categoria_id')->nullable();         // categoria de receita no financeiro
            $t->unsignedTinyInteger('dia_vencimento')->default(10);
            $t->json('formas')->nullable();                    // boleto, pix, cartao, transferencia
            $t->decimal('multa_percentual', 5, 2)->default(0);
            $t->decimal('juros_mes_percentual', 5, 2)->default(0);
            $t->boolean('ativo')->default(true);
            $t->timestamps();
        });

        Schema::create('cobrancas', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('ano');
            $t->unsignedInteger('sequencial');
            $t->string('numero', 20)->unique();
            $t->foreignId('associado_id')->index();
            $t->foreignId('tipo_id')->index();
            $t->string('descricao', 300);
            $t->decimal('valor', 10, 2);
            $t->date('vencimento')->index();
            $t->date('competencia')->nullable();               // mês de referência (mensalidade)
            $t->string('status', 15)->default('pendente')->index(); // pendente | paga | cancelada
            $t->string('provedor', 20)->default('manual');     // manual | asaas | n8n
            $t->string('provedor_id', 120)->nullable()->index();
            $t->string('link_pagamento', 500)->nullable();     // página do provedor (cartão, boleto, Pix)
            $t->string('boleto_url', 500)->nullable();
            $t->string('linha_digitavel', 80)->nullable();
            $t->text('pix_copia_cola')->nullable();
            $t->longText('pix_qrcode')->nullable();            // imagem base64 (quando o provedor manda)
            $t->string('erro_provedor', 300)->nullable();
            $t->date('pago_em')->nullable();
            $t->decimal('valor_pago', 10, 2)->nullable();
            $t->string('forma_pagamento', 20)->nullable();
            $t->string('baixa_origem', 20)->nullable();        // provedor | extrato | manual
            $t->foreignId('pagamento_id')->nullable();
            $t->foreignId('criado_por')->nullable();
            $t->foreignId('baixado_por')->nullable();
            $t->string('observacao', 500)->nullable();
            $t->timestamps();
            $t->unique(['ano', 'sequencial']);
        });

        Schema::create('cobranca_config', function (Blueprint $t) {
            $t->id();
            $t->string('provedor', 20)->default('manual');     // manual | asaas | n8n
            $t->string('ambiente', 10)->default('sandbox');    // sandbox | producao (Asaas)
            $t->boolean('associado_ve')->default(true);        // cobranças aparecem na Minha Página
            $t->string('pix_chave', 120)->nullable();          // Pix sem contrato (QR estático com valor)
            $t->string('pix_recebedor', 60)->nullable();
            $t->string('pix_cidade', 30)->nullable();
            $t->text('dados_transferencia')->nullable();       // banco, agência, conta, CNPJ
            $t->text('instrucoes')->nullable();                // texto que o associado vê
            $t->foreignId('conta_bancaria_id')->nullable();    // conta onde as cobranças caem (financeiro)
            $t->timestamps();
        });
        DB::table('cobranca_config')->insert(['provedor' => 'manual', 'ambiente' => 'sandbox', 'associado_ve' => true,
            'pix_recebedor' => 'ASPRA PM RN', 'pix_cidade' => 'NATAL',
            'instrucoes' => 'Pague pelo meio que preferir. Pagamentos por Pix ou transferência são conferidos pelo financeiro da ASPRA no extrato do banco.',
            'created_at' => now(), 'updated_at' => now()]);

        DB::table('cobranca_tipos')->insert([
            ['nome' => 'Mensalidade social', 'descricao' => 'Contribuição mensal do associado (Estatuto)', 'valor' => 0, 'recorrencia' => 'mensal', 'gera_mensalidade' => true,
                'dia_vencimento' => 10, 'formas' => json_encode(['pix', 'boleto', 'cartao', 'transferencia']), 'ativo' => true, 'created_at' => now(), 'updated_at' => now()],
            ['nome' => 'Taxa de inscrição em evento', 'descricao' => 'Exemplo de outra cobrança (edite ou desative)', 'valor' => 0, 'recorrencia' => 'unica', 'gera_mensalidade' => false,
                'dia_vencimento' => 10, 'formas' => json_encode(['pix', 'boleto', 'cartao']), 'ativo' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Extrato do banco importado (OFX): cada transação uma vez só, e o que foi feito com ela
        Schema::create('financeiro_extrato_importado', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conta_id')->nullable()->index();
            $t->string('fitid', 120);
            $t->date('data');
            $t->decimal('valor', 12, 2);
            $t->string('descricao', 255)->nullable();
            $t->string('destino', 20);                  // cobranca | lancamento | ignorada
            $t->unsignedBigInteger('destino_id')->nullable();
            $t->foreignId('importado_por')->nullable();
            $t->timestamps();
            $t->unique(['conta_id', 'fitid']);
        });

        // Contador: só leitura, nas áreas que a ASPRA escolher
        Schema::create('contador_config', function (Blueprint $t) {
            $t->id();
            $t->json('areas')->nullable();
            $t->boolean('mostrar_nomes')->default(false);       // nomes dos associados nas receitas
            $t->timestamps();
        });
        DB::table('contador_config')->insert(['areas' => json_encode(['lancamentos', 'extrato', 'relatorios', 'exportar']), 'mostrar_nomes' => false,
            'created_at' => now(), 'updated_at' => now()]);
        if (!Schema::hasColumn('users', 'acesso_expira_em')) {
            Schema::table('users', fn (Blueprint $t) => $t->date('acesso_expira_em')->nullable());
        }
        Role::findOrCreate('contador', 'web');
    }

    public function down(): void
    {
        Schema::dropIfExists('contador_config');
        Schema::dropIfExists('financeiro_extrato_importado');
        Schema::dropIfExists('cobranca_config');
        Schema::dropIfExists('cobrancas');
        Schema::dropIfExists('cobranca_tipos');
        if (Schema::hasColumn('users', 'acesso_expira_em')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('acesso_expira_em'));
        }
    }
};
