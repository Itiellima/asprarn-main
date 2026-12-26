<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Declarações e documentos que o associado baixa pela Minha Página: só com autorização
 * do presidente ou do diretor responsável (decisão do presidente em 25/12/2026). Tudo editável
 * em Administração → Cadastros do sistema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documentos_associado_tipos', function (Blueprint $t) {
            $t->id();
            $t->string('chave', 60)->unique();
            $t->string('nome', 150);
            $t->string('descricao', 300)->nullable();
            $t->boolean('disponivel')->default(true);          // aparece para o associado pedir
            $t->boolean('exige_autorizacao')->default(true);   // sem autorização não baixa
            $t->foreignId('diretoria_funcao_id')->nullable();  // diretor responsável (pelo cargo, segue o mandato)
            $t->foreignId('responsavel_user_id')->nullable();  // ou uma pessoa
            $t->unsignedSmallInteger('validade_dias')->default(30); // dias para baixar depois de autorizado
            $t->unsignedSmallInteger('ordem')->default(100);
            $t->timestamps();
        });

        Schema::create('documentos_associado_pedidos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('associado_id')->index();
            $t->foreignId('tipo_id')->index();
            $t->foreignId('pedido_por')->nullable();
            $t->string('finalidade', 300)->nullable();
            $t->string('status', 20)->default('pendente')->index(); // pendente | autorizado | recusado | cancelado
            $t->foreignId('decidido_por')->nullable();
            $t->timestamp('decidido_em')->nullable();
            $t->string('observacao', 500)->nullable();
            $t->date('valido_ate')->nullable();
            $t->unsignedInteger('downloads')->default(0);
            $t->timestamp('baixado_em')->nullable();
            $t->timestamps();
        });

        $agora = now();
        $tipos = [
            ['declaracao', 'Declaração de associado', 'Declara que é associado da ASPRA PM/RN.'],
            ['sesc', 'Declaração para o SESC', null],
            ['unp', 'Declaração para a UnP (convênio)', null],
            ['declaracao-associado-promocao', 'Declaração de associado (promoções)', null],
            ['declaracao-hipossuficiencia-acp', 'Declaração de hipossuficiência (ACP das promoções)', null],
            ['declaracao-inexistencia-duplicidade-acp', 'Declaração de inexistência de outra execução (ACP das promoções)', null],
            ['termo-de-adesao-acp', 'Termo de adesão à ACP', null],
            ['beneficiarios-procuracao', 'Beneficiários e procuração', null],
            ['requerimento', 'Requerimento de filiação (2ª via)', null],
            ['desfiliacao', 'Requerimento de desfiliação', null],
        ];
        foreach ($tipos as $i => [$chave, $nome, $descricao]) {
            DB::table('documentos_associado_tipos')->insert([
                'chave' => $chave, 'nome' => $nome, 'descricao' => $descricao, 'disponivel' => true, 'exige_autorizacao' => true,
                'validade_dias' => 30, 'ordem' => ($i + 1) * 10, 'created_at' => $agora, 'updated_at' => $agora,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('documentos_associado_pedidos');
        Schema::dropIfExists('documentos_associado_tipos');
    }
};
