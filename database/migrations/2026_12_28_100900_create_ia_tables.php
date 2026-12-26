<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Assistente de IA para a equipe (Claude ou outra IA compatível). A chave da IA fica só no .env do servidor.
 * O texto enviado e recebido não é guardado; só o registro de uso (quem, quando, função, tamanho).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ia_configuracao', function (Blueprint $t) {
            $t->id();
            $t->boolean('ativo')->default(false);
            $t->string('provedor', 20)->default('anthropic'); // anthropic | openai (qualquer IA compatível com a API da OpenAI)
            $t->string('modelo', 80)->default('claude-sonnet-5-5');
            $t->json('perfis')->nullable();   // perfis que podem usar
            $t->json('funcoes')->nullable();  // funções ligadas
            $t->unsignedInteger('limite_mensal')->default(200); // usos por pessoa por mês (0 = sem limite)
            $t->boolean('mascarar_dados')->default(true);       // troca CPF, telefone e e-mail por [CPF] etc. antes de enviar
            $t->text('instrucoes')->nullable();                 // orientação geral da ASPRA para a IA
            $t->boolean('conector_ativo')->default(false);      // conector para usar o sistema de dentro do Claude (ou outra IA com MCP)
            $t->unsignedSmallInteger('conector_validade_dias')->default(90);
            $t->timestamps();
        });
        DB::table('ia_configuracao')->insert([
            'ativo' => false, 'provedor' => 'anthropic', 'modelo' => 'claude-sonnet-5-5',
            'perfis' => json_encode(['presidente', 'presidente_deliberativo', 'admin', 'moderador', 'financeiro', 'advogado', 'estagiario', 'secretaria_juridica']),
            'funcoes' => json_encode(['redigir', 'revisar', 'resumir_processo', 'sugerir_resposta', 'resumir_caso', 'assistente']),
            'limite_mensal' => 200, 'mascarar_dados' => true, 'conector_ativo' => false, 'conector_validade_dias' => 90,
            'instrucoes' => "Você ajuda a equipe da ASPRA PM/RN (Associação dos Praças da Polícia Militar do RN). Escreva em português do Brasil, com linguagem clara, formal e respeitosa. Não invente fatos, números, leis ou datas: quando faltar informação, deixe ___ para a equipe completar.",
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::create('ia_usos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('funcao', 30);
            $t->string('provedor', 20);
            $t->string('modelo', 80);
            $t->string('contexto_tipo', 40)->nullable();
            $t->unsignedBigInteger('contexto_id')->nullable();
            $t->unsignedInteger('tokens_entrada')->default(0);
            $t->unsignedInteger('tokens_saida')->default(0);
            $t->boolean('sucesso')->default(true);
            $t->string('erro', 300)->nullable();
            $t->timestamp('created_at')->nullable()->index();
        });

        // Chave pessoal de cada pessoa da equipe para o conector (guardada só como hash; mostrada uma vez)
        Schema::create('ia_conector_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->index();
            $t->string('nome', 80);
            $t->string('token_hash', 64)->unique();
            $t->string('final', 6);                  // últimos caracteres, para a pessoa reconhecer
            $t->timestamp('ultimo_uso_em')->nullable();
            $t->timestamp('expira_em')->nullable();
            $t->timestamp('revogado_em')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ia_conector_tokens');
        Schema::dropIfExists('ia_usos');
        Schema::dropIfExists('ia_configuracao');
    }
};
