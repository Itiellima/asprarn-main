<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5 – Protocolo ASPRA (processos e documentos, no estilo do SEI).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->criar('protocolo_unidades', function (Blueprint $table) {
            $table->id();
            $table->string('sigla', 20)->unique();
            $table->string('nome');
            $table->foreignId('regional_id')->nullable()->constrained('regionais')->nullOnDelete();
            $table->boolean('recebe_do_associado')->default(false); // porta de entrada dos pedidos dos associados
            $table->boolean('ativa')->default(true);
            $table->timestamps();
        });

        $this->criar('protocolo_unidade_user', function (Blueprint $table) {
            $table->foreignId('unidade_id')->constrained('protocolo_unidades')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['unidade_id', 'user_id']);
        });

        $this->criar('protocolo_tipos', function (Blueprint $table) {
            $table->id();
            $table->string('nome');
            $table->unsignedSmallInteger('prazo_dias')->nullable();
            $table->boolean('associado_pode_abrir')->default(false);
            $table->string('nivel_acesso_padrao', 10)->default('restrito');
            $table->foreignId('unidade_inicial_id')->nullable()->constrained('protocolo_unidades')->nullOnDelete();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        $this->criar('protocolo_processos', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('ano');
            $table->unsignedInteger('sequencial');
            $table->string('numero', 20)->unique(); // 000123/2026
            $table->foreignId('tipo_id')->constrained('protocolo_tipos');
            $table->string('assunto');
            $table->text('especificacao')->nullable();
            $table->foreignId('interessado_associado_id')->nullable()->constrained('associados')->nullOnDelete();
            $table->string('interessado_nome')->nullable();
            $table->string('nivel_acesso', 10)->default('restrito'); // publico | restrito | sigiloso
            $table->string('status', 15)->default('aberto'); // aberto | sobrestado | concluido | arquivado
            $table->foreignId('unidade_geradora_id')->constrained('protocolo_unidades');
            $table->foreignId('aberto_por')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('aberto_pelo_associado')->default(false);
            $table->boolean('aguardando_interessado')->default(false); // diligência
            $table->date('prazo_interessado')->nullable();
            $table->text('motivo_sobrestamento')->nullable();
            $table->timestamp('concluido_em')->nullable();
            $table->timestamps();
            $table->unique(['ano', 'sequencial']);
        });

        // Onde o processo está aberto (pode estar em mais de um setor ao mesmo tempo, como no SEI)
        $this->criar('protocolo_processo_unidade', function (Blueprint $table) {
            $table->id();
            $table->foreignId('processo_id')->constrained('protocolo_processos')->cascadeOnDelete();
            $table->foreignId('unidade_id')->constrained('protocolo_unidades')->cascadeOnDelete();
            $table->foreignId('enviado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('enviado_em')->nullable();
            $table->foreignId('recebido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recebido_em')->nullable();
            $table->date('prazo')->nullable();
            $table->unique(['processo_id', 'unidade_id']);
        });

        // Por onde o processo já passou (define quem vê processo restrito)
        $this->criar('protocolo_processo_tramitou', function (Blueprint $table) {
            $table->foreignId('processo_id')->constrained('protocolo_processos')->cascadeOnDelete();
            $table->foreignId('unidade_id')->constrained('protocolo_unidades')->cascadeOnDelete();
            $table->primary(['processo_id', 'unidade_id']);
        });

        // Processo sigiloso: só quem foi credenciado
        $this->criar('protocolo_credenciais', function (Blueprint $table) {
            $table->foreignId('processo_id')->constrained('protocolo_processos')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('concedida_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('concedida_em')->nullable();
            $table->primary(['processo_id', 'user_id']);
        });

        $this->criar('protocolo_documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('processo_id')->constrained('protocolo_processos')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordem');
            $table->string('especie', 20); // despacho, oficio, memorando, parecer, decisao, requerimento, certidao, externo
            $table->string('titulo');
            $table->longText('conteudo')->nullable(); // documento escrito no sistema
            $table->string('arquivo')->nullable(); // documento externo (PDF/imagem)
            $table->string('arquivo_nome')->nullable();
            $table->string('arquivo_mime', 100)->nullable();
            $table->string('hash', 64)->nullable();
            $table->foreignId('unidade_id')->nullable()->constrained('protocolo_unidades')->nullOnDelete();
            $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('enviado_pelo_interessado')->default(false);
            $table->boolean('visivel_interessado')->default(false);
            $table->string('status', 12)->default('rascunho'); // rascunho | assinado | cancelado (externo nasce "assinado"/juntado)
            $table->timestamp('finalizado_em')->nullable();
            $table->text('cancelado_motivo')->nullable();
            $table->foreignId('cancelado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelado_em')->nullable();
            $table->timestamps();
            $table->unique(['processo_id', 'ordem']);
        });

        $this->criar('protocolo_documento_assinaturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('documento_id')->constrained('protocolo_documentos')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nome');
            $table->string('cargo')->nullable();
            $table->string('codigo', 20)->unique();
            $table->string('hash', 64);
            $table->string('ip', 45)->nullable();
            $table->timestamp('assinado_em')->useCurrent();
        });

        $this->criar('protocolo_andamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('processo_id')->constrained('protocolo_processos')->cascadeOnDelete();
            $table->string('tipo', 30);
            $table->text('descricao');
            $table->foreignId('unidade_id')->nullable()->constrained('protocolo_unidades')->nullOnDelete();
            $table->foreignId('para_unidade_id')->nullable()->constrained('protocolo_unidades')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_nome')->nullable();
            $table->boolean('visivel_interessado')->default(false);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['processo_id', 'created_at']);
        });

        $this->sementes();
    }

    /** Reexecutável: se a migration parou no meio (o MariaDB não desfaz DDL), cria só o que falta */
    private function criar(string $tabela, \Closure $definicao): void
    {
        if (!Schema::hasTable($tabela)) {
            Schema::create($tabela, $definicao);
        }
    }

    /** Setores e tipos iniciais – sugestões, editáveis em Protocolo → Configurar */
    private function sementes(): void
    {
        $agora = now();

        if (DB::table('protocolo_unidades')->exists()) {
            return; // já semeado numa execução anterior
        }

        $unidades = [
            ['PROTOCOLO', 'Atendimento e Protocolo', true],
            ['PRES', 'Presidência', false],
            ['SEC', 'Secretaria-Geral', false],
            ['FIN', 'Diretoria Financeira (Tesouraria)', false],
            ['JUR', 'Assessoria Jurídica', false],
            ['CF', 'Conselho Fiscal', false],
            ['CD', 'Conselho Deliberativo', false],
        ];
        foreach ($unidades as [$sigla, $nome, $porta]) {
            DB::table('protocolo_unidades')->insert(['sigla' => $sigla, 'nome' => $nome, 'recebe_do_associado' => $porta, 'ativa' => true, 'created_at' => $agora, 'updated_at' => $agora]);
        }
        if (Schema::hasTable('regionais')) {
            foreach (DB::table('regionais')->where('matriz', false)->get() as $r) {
                $sigla = 'REG-' . mb_strtoupper(mb_substr(preg_replace('/[^A-Za-z]/', '', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', str_replace('Regional', '', $r->nome))), 0, 12));
                if (DB::table('protocolo_unidades')->where('sigla', $sigla)->exists()) {
                    $sigla = mb_substr($sigla, 0, 14) . '-' . $r->id; // sigla é única: duas regionais com nome parecido
                }
                DB::table('protocolo_unidades')->insert(['sigla' => $sigla, 'nome' => $r->nome, 'regional_id' => $r->id, 'ativa' => true, 'created_at' => $agora, 'updated_at' => $agora]);
            }
        }

        $protocolo = DB::table('protocolo_unidades')->where('sigla', 'PROTOCOLO')->value('id');
        $jur = DB::table('protocolo_unidades')->where('sigla', 'JUR')->value('id');
        $sec = DB::table('protocolo_unidades')->where('sigla', 'SEC')->value('id');
        $fin = DB::table('protocolo_unidades')->where('sigla', 'FIN')->value('id');

        $tipos = [
            ['Requerimento do associado', 15, true, 'restrito', $protocolo],
            ['Pedido de assistência jurídica', 10, true, 'sigiloso', $jur],
            ['Pedido de auxílio ou benefício', 15, true, 'restrito', $protocolo],
            ['Atualização cadastral', 5, true, 'restrito', $sec],
            ['Reclamação, sugestão ou elogio', 15, true, 'restrito', $protocolo],
            ['Comunicação interna', null, false, 'restrito', null],
            ['Ofício recebido', 10, false, 'publico', $sec],
            ['Ofício expedido', null, false, 'publico', $sec],
            ['Contratos e convênios', null, false, 'restrito', $fin],
            ['Processo administrativo interno', 30, false, 'sigiloso', null],
        ];
        foreach ($tipos as [$nome, $prazo, $assoc, $nivel, $unidade]) {
            DB::table('protocolo_tipos')->insert([
                'nome' => $nome, 'prazo_dias' => $prazo, 'associado_pode_abrir' => $assoc, 'nivel_acesso_padrao' => $nivel,
                'unidade_inicial_id' => $unidade, 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora,
            ]);
        }
    }

    public function down(): void
    {
        foreach (['protocolo_andamentos', 'protocolo_documento_assinaturas', 'protocolo_documentos', 'protocolo_credenciais',
            'protocolo_processo_tramitou', 'protocolo_processo_unidade', 'protocolo_processos', 'protocolo_tipos',
            'protocolo_unidade_user', 'protocolo_unidades'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
