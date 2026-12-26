<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Processos na área do associado (25/12/2026): dados públicos do processo (classe, vara/órgão, instância, magistrado,
 * última movimentação, decisões) — preenchidos pela equipe ou atualizados pela API pública do CNJ (DataJud).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jur_casos', function (Blueprint $t) {
            $t->string('classe', 150)->nullable()->after('orgao');
            $t->string('instancia', 60)->nullable()->after('classe');           // 1º grau, 2º grau, Turma Recursal, STJ, STF, administrativo...
            $t->string('magistrado', 150)->nullable()->after('instancia');      // juiz, desembargador ou relator
            $t->string('ultima_movimentacao', 300)->nullable()->after('magistrado');
            $t->timestamp('ultima_movimentacao_em')->nullable()->after('ultima_movimentacao');
            $t->timestamp('datajud_atualizado_em')->nullable();
            $t->string('datajud_erro', 200)->nullable();
        });

        Schema::create('jur_movimentos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('caso_id')->index();
            $t->timestamp('data_hora')->nullable()->index();
            $t->string('nome', 255);
            $t->string('complemento', 500)->nullable();
            $t->string('orgao', 200)->nullable();
            $t->boolean('decisao')->default(false);       // sentença, decisão, acórdão, despacho com conteúdo decisório
            $t->string('origem', 10)->default('datajud'); // datajud | manual
            $t->string('chave', 64);                      // evita repetir o mesmo movimento
            $t->timestamps();
            $t->unique(['caso_id', 'chave']);
        });

        Schema::table('users', function (Blueprint $t) {
            $t->boolean('ocultar_processos_arquivados')->default(false); // escolha do associado na Minha Página
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('ocultar_processos_arquivados'));
        Schema::dropIfExists('jur_movimentos');
        Schema::table('jur_casos', fn (Blueprint $t) => $t->dropColumn(['classe', 'instancia', 'magistrado', 'ultima_movimentacao', 'ultima_movimentacao_em', 'datajud_atualizado_em', 'datajud_erro']));
    }
};
