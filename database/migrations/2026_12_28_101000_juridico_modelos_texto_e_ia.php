<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Peças redigidas com IA no Jurídico (25/12/2026):
 * - modelos em texto (escritos no sistema), além dos modelos em Word;
 * - orientação para a IA em cada modelo (teses, estrutura, pedidos de praxe);
 * - função "redigir_peca" na configuração da IA.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jur_modelos', function (Blueprint $t) {
            $t->string('arquivo_word')->nullable()->change();
            $t->longText('conteudo_html')->nullable()->after('arquivo_visual_law');
            $t->text('instrucoes_ia')->nullable()->after('conteudo_html');
        });

        Schema::table('ia_configuracao', function (Blueprint $t) {
            $t->unsignedTinyInteger('nivel_dados')->default(1)->after('mascarar_dados'); // níveis de segurança (IaConfiguracao::NIVEIS)
            // Quem pode liberar, caso a caso, os dados pessoais de um associado para a IA (sempre com motivo e auditoria)
            $t->json('perfis_liberam_dados')->nullable()->after('nivel_dados');
        });
        DB::table('ia_configuracao')->update(['perfis_liberam_dados' => json_encode(['presidente', 'presidente_deliberativo', 'admin', 'moderador', 'financeiro', 'conselho_fiscal', 'advogado', 'secretaria_juridica'])]);

        $c = DB::table('ia_configuracao')->first();
        if ($c) {
            $funcoes = json_decode($c->funcoes ?? '[]', true) ?: [];
            if (!in_array('redigir_peca', $funcoes, true)) {
                $funcoes[] = 'redigir_peca';
            }
            DB::table('ia_configuracao')->where('id', $c->id)->update(['funcoes' => json_encode($funcoes)]);
        }
    }

    public function down(): void
    {
        Schema::table('jur_modelos', fn (Blueprint $t) => $t->dropColumn(['conteudo_html', 'instrucoes_ia']));
        Schema::table('ia_configuracao', fn (Blueprint $t) => $t->dropColumn(['nivel_dados', 'perfis_liberam_dados']));
    }
};
