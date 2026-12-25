<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Protocolo – ferramentas no estilo do SEI (pedido do presidente em 25/12/2026):
 * - tipos de documento cadastráveis (internos e externos), com modelo de texto;
 * - documento interno com formatação (HTML limpo);
 * - pedido de assinatura a outra pessoa e assinatura em bloco;
 * - publicação de documento para os associados, com ciência;
 * - relacionamento e anexação de processos;
 * - ciência em processo/documento, acompanhamento especial e anotação do setor.
 * Reexecutável, como as demais (o MariaDB não desfaz DDL).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->criar('protocolo_tipos_documento', function (Blueprint $t) {
            $t->id();
            $t->string('chave', 20)->unique(); // gravada em protocolo_documentos.especie
            $t->string('nome', 80);
            $t->string('grupo', 10)->default('interno'); // interno (escrito no sistema) | externo (arquivo juntado)
            $t->longText('modelo')->nullable(); // texto inicial, com [NUMERO_PROCESSO], [INTERESSADO]...
            $t->boolean('publicavel')->default(false); // sugere publicar para os associados (edital, convocação...)
            $t->boolean('ativo')->default(true);
            $t->unsignedSmallInteger('ordem')->default(100);
            $t->timestamps();
        });

        if (!Schema::hasColumn('protocolo_documentos', 'formato')) {
            Schema::table('protocolo_documentos', fn (Blueprint $t) => $t->string('formato', 10)->default('texto')); // texto | html
        }

        $this->criar('protocolo_assinatura_pedidos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('documento_id')->constrained('protocolo_documentos')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete(); // quem deve assinar
            $t->foreignId('solicitado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->string('cargo')->nullable();
            $t->string('mensagem', 500)->nullable();
            $t->timestamp('atendido_em')->nullable();
            $t->timestamp('cancelado_em')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'atendido_em', 'cancelado_em'], 'prot_assin_pedidos_pendentes_index');
        });

        $this->criar('protocolo_publicacoes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('documento_id')->constrained('protocolo_documentos')->cascadeOnDelete();
            $t->foreignId('processo_id')->constrained('protocolo_processos')->cascadeOnDelete();
            $t->string('titulo');
            $t->string('alcance', 10)->default('todos'); // todos | regional
            $t->foreignId('regional_id')->nullable()->constrained('regionais')->nullOnDelete();
            $t->boolean('exige_ciencia')->default(true);
            $t->boolean('no_site')->default(false);
            $t->json('canais')->nullable(); // painel sempre; email e whatsapp opcionais
            $t->unsignedInteger('total_destinatarios')->default(0);
            $t->foreignId('publicado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('publicado_em')->useCurrent();
            $t->timestamp('retirada_em')->nullable();
            $t->foreignId('retirada_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        $this->criar('protocolo_publicacao_destinatarios', function (Blueprint $t) {
            $t->id();
            $t->foreignId('publicacao_id')->constrained('protocolo_publicacoes')->cascadeOnDelete();
            $t->foreignId('associado_id')->constrained('associados')->cascadeOnDelete();
            $t->timestamp('visualizado_em')->nullable();
            $t->timestamp('ciente_em')->nullable();
            $t->string('ciente_ip', 45)->nullable();
            $t->timestamp('email_em')->nullable();
            $t->timestamp('whatsapp_em')->nullable();
            $t->unique(['publicacao_id', 'associado_id'], 'prot_publ_dest_unique');
            $t->index(['associado_id', 'ciente_em']);
        });

        $this->criar('protocolo_relacionamentos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('processo_id')->constrained('protocolo_processos')->cascadeOnDelete();
            $t->foreignId('relacionado_id')->constrained('protocolo_processos')->cascadeOnDelete();
            $t->string('tipo', 12)->default('relacionado'); // relacionado | anexado
            $t->string('motivo', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('desfeito_em')->nullable();
            $t->foreignId('desfeito_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        if (!Schema::hasColumn('protocolo_processos', 'anexado_a_id')) {
            Schema::table('protocolo_processos', fn (Blueprint $t) => $t->foreignId('anexado_a_id')->nullable()->constrained('protocolo_processos')->nullOnDelete());
        }

        $this->criar('protocolo_ciencias', function (Blueprint $t) {
            $t->id();
            $t->foreignId('processo_id')->constrained('protocolo_processos')->cascadeOnDelete();
            $t->foreignId('documento_id')->nullable()->constrained('protocolo_documentos')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('unidade_id')->nullable()->constrained('protocolo_unidades')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['processo_id', 'documento_id']);
        });

        $this->criar('protocolo_acompanhamentos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('processo_id')->constrained('protocolo_processos')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('observacao', 255)->nullable();
            $t->timestamps();
            $t->unique(['processo_id', 'user_id']);
        });

        $this->criar('protocolo_anotacoes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('processo_id')->constrained('protocolo_processos')->cascadeOnDelete();
            $t->foreignId('unidade_id')->constrained('protocolo_unidades')->cascadeOnDelete();
            $t->text('texto');
            $t->boolean('prioridade')->default(false);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['processo_id', 'unidade_id']);
        });

        $this->sementes();
    }

    public function down(): void
    {
        foreach (['protocolo_anotacoes', 'protocolo_acompanhamentos', 'protocolo_ciencias', 'protocolo_relacionamentos',
            'protocolo_publicacao_destinatarios', 'protocolo_publicacoes', 'protocolo_assinatura_pedidos', 'protocolo_tipos_documento'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasColumn('protocolo_processos', 'anexado_a_id')) {
            Schema::table('protocolo_processos', fn (Blueprint $t) => $t->dropConstrainedForeignId('anexado_a_id'));
        }
        if (Schema::hasColumn('protocolo_documentos', 'formato')) {
            Schema::table('protocolo_documentos', fn (Blueprint $t) => $t->dropColumn('formato'));
        }
    }

    private function criar(string $tabela, \Closure $definicao): void
    {
        if (!Schema::hasTable($tabela)) {
            Schema::create($tabela, $definicao);
        }
    }

    /** Tipos iniciais – os 7 que já existiam (mesmas chaves) e os novos; tudo editável em Protocolo → Configurar */
    private function sementes(): void
    {
        $cab = '<p><strong>Processo nº [NUMERO_PROCESSO]</strong><br>Interessado: [INTERESSADO]<br>Assunto: [ASSUNTO]</p>';
        $fecho = '<p>Natal/RN, [DATA_EXTENSO].</p>';
        $internos = [
            ['despacho', 'Despacho', $cab . '<p>Encaminhe-se a(o) ... para ...</p>' . $fecho, false],
            ['oficio', 'Ofício', '<p>Ofício nº ___/[ANO] – ASPRA PM/RN</p><p>A(o) Senhor(a)<br>...</p><p><strong>Assunto:</strong> [ASSUNTO]</p><p>Senhor(a) ...,</p><p>...</p><p>Atenciosamente,</p>' . $fecho, false],
            ['memorando', 'Memorando', '<p>Memorando nº ___/[ANO] – [SETOR]</p><p>Ao(À) ...</p><p><strong>Assunto:</strong> [ASSUNTO]</p><p>...</p>' . $fecho, false],
            ['parecer', 'Parecer', $cab . '<p><strong>I – Relatório</strong></p><p>...</p><p><strong>II – Fundamentação</strong></p><p>...</p><p><strong>III – Conclusão</strong></p><p>...</p>' . $fecho, false],
            ['decisao', 'Decisão', $cab . '<p>Vistos.</p><p>...</p><p>Decido: ...</p>' . $fecho, false],
            ['certidao', 'Certidão', '<p>CERTIFICO, para os devidos fins, que ...</p>' . $fecho, false],
            ['requerimento', 'Requerimento', '<p>À ASPRA PM/RN</p><p>[INTERESSADO] vem requerer ...</p><p>Nestes termos, pede deferimento.</p>' . $fecho, false],
            ['edital', 'Edital', '<p style="text-align:center"><strong>EDITAL Nº ___/[ANO]</strong></p><p>O Presidente da ASPRA PM/RN, no uso de suas atribuições estatutárias, torna público ...</p>' . $fecho, true],
            ['convocacao', 'Edital de convocação', '<p style="text-align:center"><strong>EDITAL DE CONVOCAÇÃO</strong></p><p>O Presidente da ASPRA PM/RN, com base no Estatuto, CONVOCA os associados para a Assembleia Geral ..., a realizar-se no dia ___, às ___ horas, em primeira convocação, e às ___ horas, em segunda convocação, no local ___, para tratar da seguinte ordem do dia:</p><ol><li>...</li></ol>' . $fecho, true],
            ['carta', 'Carta', '<p>Prezado(a) associado(a),</p><p>...</p><p>Atenciosamente,</p>' . $fecho, true],
            ['comunicado', 'Comunicado', '<p style="text-align:center"><strong>COMUNICADO</strong></p><p>A ASPRA PM/RN comunica aos seus associados que ...</p>' . $fecho, true],
            ['circular', 'Circular', '<p style="text-align:center"><strong>CIRCULAR Nº ___/[ANO]</strong></p><p>...</p>' . $fecho, true],
            ['nota', 'Nota oficial', '<p style="text-align:center"><strong>NOTA OFICIAL</strong></p><p>...</p>' . $fecho, true],
            ['ata', 'Ata', '<p style="text-align:center"><strong>ATA DA REUNIÃO ...</strong></p><p>Aos ___ dias do mês de ___ de [ANO], ...</p>', false],
            ['portaria', 'Portaria', '<p style="text-align:center"><strong>PORTARIA Nº ___/[ANO]</strong></p><p>O Presidente da ASPRA PM/RN, no uso de suas atribuições, RESOLVE:</p><p>Art. 1º ...</p>' . $fecho, false],
            ['resolucao', 'Resolução', '<p style="text-align:center"><strong>RESOLUÇÃO Nº ___/[ANO]</strong></p><p>...</p>' . $fecho, false],
            ['notificacao', 'Notificação', '<p>Notificado(a): [INTERESSADO]</p><p>Fica Vossa Senhoria NOTIFICADO(A) de que ...</p>' . $fecho, false],
            ['declaracao', 'Declaração', '<p>DECLARO, para os devidos fins, que ...</p>' . $fecho, false],
            ['informacao', 'Informação', $cab . '<p>Informo que ...</p>' . $fecho, false],
            ['relatorio', 'Relatório', $cab . '<p>...</p>' . $fecho, false],
            ['termo', 'Termo', '<p style="text-align:center"><strong>TERMO DE ...</strong></p><p>...</p>' . $fecho, false],
        ];
        $externos = [
            ['ext_documento', 'Documento externo (geral)'], ['ext_comprovante', 'Comprovante'], ['ext_pessoal', 'Documento pessoal'],
            ['ext_procuracao', 'Procuração'], ['ext_certidao', 'Certidão (externa)'], ['ext_oficio', 'Ofício recebido'],
            ['ext_contracheque', 'Contracheque'], ['ext_laudo', 'Laudo / atestado'], ['ext_nota_fiscal', 'Nota fiscal / recibo'],
            ['ext_contrato', 'Contrato'], ['ext_foto', 'Foto / imagem'], ['ext_decisao', 'Decisão judicial'],
        ];

        $ordem = 0;
        foreach ($internos as [$chave, $nome, $modelo, $publicavel]) {
            $ordem += 10;
            if (!DB::table('protocolo_tipos_documento')->where('chave', $chave)->exists()) {
                DB::table('protocolo_tipos_documento')->insert(['chave' => $chave, 'nome' => $nome, 'grupo' => 'interno', 'modelo' => $modelo,
                    'publicavel' => $publicavel, 'ativo' => true, 'ordem' => $ordem, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        foreach ($externos as [$chave, $nome]) {
            $ordem += 10;
            if (!DB::table('protocolo_tipos_documento')->where('chave', $chave)->exists()) {
                DB::table('protocolo_tipos_documento')->insert(['chave' => $chave, 'nome' => $nome, 'grupo' => 'externo', 'modelo' => null,
                    'publicavel' => false, 'ativo' => true, 'ordem' => $ordem, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }
};
