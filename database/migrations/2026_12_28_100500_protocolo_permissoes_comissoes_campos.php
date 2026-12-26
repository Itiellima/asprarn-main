<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Protocolo – decisões do presidente em 25/12/2026:
 * - quem publica para os associados é configurável: Presidente, Diretor de Comunicação Social (qualquer tipo),
 *   Diretor Social (convênios)... por cargo da Diretoria (segue o mandato) ou por pessoa;
 * - setores novos (Diretoria Executiva e Assembleia Geral, a última instância);
 * - campos a mais por tipo de processo, cadastráveis sem programação;
 * - funções em processo (presidente da sindicância, escrivão, relator...), com poderes no processo.
 * Reexecutável.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->criar('protocolo_publicadores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('diretoria_funcao_id')->nullable()->constrained('diretoria_funcoes')->cascadeOnDelete(); // cargo (quem estiver no mandato)
            $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete(); // ou uma pessoa
            $t->json('tipos')->nullable(); // chaves de tipos de documento; vazio = qualquer tipo
            $t->boolean('ativo')->default(true);
            $t->timestamps();
        });

        $this->criar('protocolo_funcoes', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 80);
            $t->boolean('pode_tramitar')->default(false); // enviar, sobrestar, pedir ao interessado, concluir
            $t->boolean('ativo')->default(true);
            $t->unsignedSmallInteger('ordem')->default(100);
            $t->timestamps();
        });

        $this->criar('protocolo_designacoes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('processo_id')->constrained('protocolo_processos')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('funcao_id')->constrained('protocolo_funcoes');
            $t->string('ato', 200)->nullable(); // ex.: Portaria nº 12/2026
            $t->foreignId('designado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('revogada_em')->nullable();
            $t->foreignId('revogada_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['processo_id', 'user_id', 'revogada_em']);
        });

        $this->criar('protocolo_tipo_campos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tipo_id')->constrained('protocolo_tipos')->cascadeOnDelete();
            $t->string('rotulo', 120);
            $t->string('formato', 12)->default('texto'); // texto | texto_longo | numero | valor | data | lista | sim_nao
            $t->text('opcoes')->nullable(); // lista: uma opção por linha
            $t->boolean('obrigatorio')->default(false);
            $t->boolean('associado_preenche')->default(false); // aparece no pedido feito pelo associado
            $t->boolean('ativo')->default(true);
            $t->unsignedSmallInteger('ordem')->default(100);
            $t->timestamps();
        });

        $this->criar('protocolo_processo_campos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('processo_id')->constrained('protocolo_processos')->cascadeOnDelete();
            $t->foreignId('campo_id')->constrained('protocolo_tipo_campos')->cascadeOnDelete();
            $t->text('valor')->nullable();
            $t->timestamps();
            $t->unique(['processo_id', 'campo_id']);
        });

        $this->sementes();
    }

    public function down(): void
    {
        foreach (['protocolo_processo_campos', 'protocolo_tipo_campos', 'protocolo_designacoes', 'protocolo_funcoes', 'protocolo_publicadores'] as $t) {
            Schema::dropIfExists($t);
        }
    }

    private function criar(string $tabela, \Closure $definicao): void
    {
        if (!Schema::hasTable($tabela)) {
            Schema::create($tabela, $definicao);
        }
    }

    private function sementes(): void
    {
        $agora = now();

        // Setores: Diretoria Executiva, Assembleia Geral (última instância administrativa), Comunicação Social e Diretoria Social (todos editáveis)
        foreach ([['DE', 'Diretoria Executiva'], ['AG', 'Assembleia Geral'], ['DCS', 'Diretoria de Comunicação Social'], ['DSOC', 'Diretoria Social']] as [$sigla, $nome]) {
            if (!DB::table('protocolo_unidades')->where('sigla', $sigla)->exists()) {
                DB::table('protocolo_unidades')->insert(['sigla' => $sigla, 'nome' => $nome, 'recebe_do_associado' => false, 'ativa' => true, 'created_at' => $agora, 'updated_at' => $agora]);
            }
        }

        // Funções em processo (editáveis em Protocolo → Configurar)
        if (!DB::table('protocolo_funcoes')->exists()) {
            foreach ([
                ['Presidente da sindicância', true, 10],
                ['Presidente da comissão', true, 20],
                ['Relator', false, 30],
                ['Escrivão', false, 40],
                ['Membro da comissão', false, 50],
                ['Secretário da comissão', false, 60],
            ] as [$nome, $tramita, $ordem]) {
                DB::table('protocolo_funcoes')->insert(['nome' => $nome, 'pode_tramitar' => $tramita, 'ativo' => true, 'ordem' => $ordem, 'created_at' => $agora, 'updated_at' => $agora]);
            }
        }

        // Tipos de processo disciplinar (sigilosos)
        // Tipos de processo: disciplinares (sigilosos) e comissões provisórias (regimento interno, reforma do estatuto...)
        foreach ([['Sindicância', 'sigiloso', 30], ['Processo administrativo disciplinar (PAD)', 'sigiloso', 60], ['Comissão provisória (regimento, estatuto...)', 'restrito', 90]] as [$nome, $nivel, $prazo]) {
            if (!DB::table('protocolo_tipos')->where('nome', $nome)->exists()) {
                DB::table('protocolo_tipos')->insert(['nome' => $nome, 'prazo_dias' => $prazo, 'associado_pode_abrir' => false, 'nivel_acesso_padrao' => $nivel,
                    'unidade_inicial_id' => null, 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora]);
            }
        }

        // Tipos de documento para convênios e para os processos disciplinares
        $fecho = '<p>Natal/RN, [DATA_EXTENSO].</p>';
        $novos = [
            ['convenio', 'Convênio (divulgação)', '<p style="text-align:center"><strong>NOVO CONVÊNIO</strong></p><p>A ASPRA PM/RN informa aos associados o convênio firmado com ..., que oferece ...</p><p><strong>Como usar:</strong> ...</p>' . $fecho, true],
            ['termo_abertura', 'Termo de abertura', '<p style="text-align:center"><strong>TERMO DE ABERTURA</strong></p><p>Aos [DATA_EXTENSO], instalou-se a comissão designada para ... no processo nº [NUMERO_PROCESSO].</p>', false],
            ['termo_depoimento', 'Termo de depoimento', '<p style="text-align:center"><strong>TERMO DE DEPOIMENTO</strong></p><p>Processo nº [NUMERO_PROCESSO]. Aos [DATA_EXTENSO], compareceu ..., que, inquirido(a), respondeu: ...</p>', false],
            ['citacao', 'Citação / intimação', '<p style="text-align:center"><strong>CITAÇÃO</strong></p><p>Fica Vossa Senhoria CITADO(A) para, no prazo de ___ dias, apresentar defesa no processo nº [NUMERO_PROCESSO] ...</p>' . $fecho, false],
            ['termo_juntada', 'Termo de juntada', '<p>Junto aos autos do processo nº [NUMERO_PROCESSO] o(s) documento(s) ...</p>' . $fecho, false],
            ['ata_comissao', 'Ata da comissão', '<p style="text-align:center"><strong>ATA DA ___ REUNIÃO DA COMISSÃO ...</strong></p><p>Aos [DATA_EXTENSO], reuniram-se os membros da comissão designada no processo nº [NUMERO_PROCESSO] ...</p>', false],
            ['minuta', 'Minuta (regimento / estatuto)', '<p style="text-align:center"><strong>MINUTA DE ...</strong></p><p><strong>CAPÍTULO I</strong></p><p>Art. 1º ...</p>', false],
            ['relatorio_final', 'Relatório final', '<p style="text-align:center"><strong>RELATÓRIO FINAL</strong></p><p><strong>I – Relatório</strong></p><p>...</p><p><strong>II – Análise</strong></p><p>...</p><p><strong>III – Conclusão e proposta</strong></p><p>...</p>' . $fecho, false],
        ];
        foreach ($novos as $i => [$chave, $nome, $modelo, $publicavel]) {
            if (!DB::table('protocolo_tipos_documento')->where('chave', $chave)->exists()) {
                DB::table('protocolo_tipos_documento')->insert(['chave' => $chave, 'nome' => $nome, 'grupo' => 'interno', 'modelo' => $modelo,
                    'publicavel' => $publicavel, 'ativo' => true, 'ordem' => 300 + $i * 10, 'created_at' => $agora, 'updated_at' => $agora]);
            }
        }

        // Quem publica: se já existirem os cargos na Diretoria, o de Comunicação Social publica qualquer tipo
        // e o Diretor Social publica convênios. A Presidência publica sempre (não precisa estar aqui).
        if (Schema::hasTable('diretoria_funcoes') && !DB::table('protocolo_publicadores')->exists()) {
            foreach (DB::table('diretoria_funcoes')->get(['id', 'nome']) as $f) {
                $nome = mb_strtolower($f->nome);
                if (str_contains($nome, 'comunica')) {
                    DB::table('protocolo_publicadores')->insert(['diretoria_funcao_id' => $f->id, 'tipos' => null, 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora]);
                } elseif (str_contains($nome, 'social')) {
                    DB::table('protocolo_publicadores')->insert(['diretoria_funcao_id' => $f->id, 'tipos' => json_encode(['convenio']), 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora]);
                }
            }
        }

        // Perfil "comissao": quem é designado num processo e não é da equipe entra no Protocolo só para os processos dele
        if (Schema::hasTable('roles') && !DB::table('roles')->where('name', 'comissao')->where('guard_name', 'web')->exists()) {
            DB::table('roles')->insert(['name' => 'comissao', 'guard_name' => 'web', 'created_at' => $agora, 'updated_at' => $agora]);
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
};
