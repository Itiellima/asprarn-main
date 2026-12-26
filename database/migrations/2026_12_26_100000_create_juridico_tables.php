<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Jurídico ASPRA – Etapa J1 (casos, triagem pelo link, documentos, modelos de peças e pasta para protocolo).
 *
 * Usa as tabelas do próprio sistema (associados, enderecos, contatos, users, auditorias): nada é copiado.
 * As tabelas do jurídico começam com "jur_". Idempotente: pode rodar de novo sem erro.
 */
return new class extends Migration
{
    public function up(): void
    {
        // OAB do advogado (sai na assinatura das peças)
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'oab')) {
                $table->string('oab', 20)->nullable();
            }
            if (!Schema::hasColumn('users', 'oab_uf')) {
                $table->string('oab_uf', 2)->nullable();
            }
        });

        $this->criar('jur_tipos_caso', function (Blueprint $table) {
            $table->id();
            $table->string('nome');
            $table->string('categoria', 20); // coletiva | execucao | individual | administrativa | consultiva
            $table->text('descricao')->nullable();
            $table->json('perguntas')->nullable();           // questionário da triagem
            $table->json('documentos_exigidos')->nullable(); // lista de documentos
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        $this->criar('jur_casos', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('ano');
            $table->unsignedInteger('sequencial');
            $table->string('numero', 20)->unique(); // JUR-000123/2026
            $table->string('titulo');
            $table->foreignId('tipo_id')->constrained('jur_tipos_caso');
            $table->string('categoria', 20);
            $table->string('etapa', 20)->default('triagem');
            $table->string('resultado', 30)->nullable();
            $table->foreignId('caso_pai_id')->nullable()->constrained('jur_casos')->nullOnDelete(); // execução individual -> ação coletiva
            $table->string('numero_processo', 30)->nullable()->index(); // CNJ
            $table->string('orgao')->nullable();
            $table->string('protocolo_aspra', 30)->nullable(); // nº do Protocolo ASPRA
            $table->boolean('sigiloso')->default(false);
            $table->text('resumo')->nullable();
            $table->foreignId('aberto_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('encerrado_em')->nullable();
            $table->timestamps();
            $table->unique(['ano', 'sequencial']);
        });

        $this->criar('jur_caso_associado', function (Blueprint $table) {
            $table->foreignId('caso_id')->constrained('jur_casos')->cascadeOnDelete();
            $table->foreignId('associado_id')->constrained('associados')->cascadeOnDelete();
            $table->string('papel', 20)->default('assistido');
            $table->primary(['caso_id', 'associado_id']);
        });

        $this->criar('jur_caso_responsaveis', function (Blueprint $table) {
            $table->foreignId('caso_id')->constrained('jur_casos')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('papel', 20); // advogado | estagiario | secretaria
            $table->primary(['caso_id', 'user_id']);
        });

        $this->criar('jur_triagens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('caso_id')->constrained('jur_casos')->cascadeOnDelete();
            $table->foreignId('associado_id')->constrained('associados')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique(); // o link em si nunca fica no banco
            $table->timestamp('expira_em')->useCurrent();
            $table->json('perguntas'); // cópia das perguntas no momento do envio
            $table->json('respostas')->nullable();
            $table->text('depoimento')->nullable();
            $table->string('status', 15)->default('pendente'); // pendente | respondida | cancelada
            $table->timestamp('aberta_em')->nullable();
            $table->timestamp('respondida_em')->nullable();
            $table->string('ip_resposta', 45)->nullable();
            $table->foreignId('criada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $this->criar('jur_documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('caso_id')->constrained('jur_casos')->cascadeOnDelete();
            $table->string('categoria', 30);
            $table->string('titulo');
            $table->string('exigido')->nullable(); // item da lista de documentos exigidos que este arquivo atende
            $table->string('arquivo');
            $table->string('nome_original');
            $table->string('mime', 120);
            $table->unsignedBigInteger('tamanho');
            $table->string('hash', 64);
            $table->string('origem', 15); // upload | triagem | modelo
            $table->foreignId('enviado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('enviado_pelo_associado')->default(false);
            $table->boolean('visivel_associado')->default(false);
            $table->boolean('incluir_protocolo')->default(false);
            $table->unsignedSmallInteger('ordem_protocolo')->nullable();
            $table->string('status', 12)->default('ativo'); // ativo | rascunho (peça) | assinado (peça) | cancelado
            $table->foreignId('modelo_id')->nullable();
            $table->text('cancelado_motivo')->nullable();
            $table->timestamps();
        });

        // Assinatura interna das peças: estagiário só vale junto com advogado
        $this->criar('jur_assinaturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('documento_id')->constrained('jur_documentos')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nome');
            $table->string('oab', 30)->nullable();
            $table->string('papel', 15); // advogado | estagiario
            $table->string('codigo', 20)->unique();
            $table->string('hash', 64);
            $table->string('ip', 45)->nullable();
            $table->timestamp('assinado_em')->useCurrent();
        });

        // Histórico do caso: só se acrescenta
        $this->criar('jur_andamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('caso_id')->constrained('jur_casos')->cascadeOnDelete();
            $table->string('tipo', 30);
            $table->text('descricao');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_nome')->nullable();
            $table->boolean('visivel_associado')->default(false);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['caso_id', 'created_at']);
        });

        $this->criar('jur_modelos', function (Blueprint $table) {
            $table->id();
            $table->string('nome');
            $table->string('categoria', 30);
            $table->foreignId('tipo_id')->nullable()->constrained('jur_tipos_caso')->nullOnDelete();
            $table->text('descricao')->nullable();
            $table->string('arquivo_word');
            $table->string('arquivo_visual_law')->nullable();
            $table->unsignedSmallInteger('versao')->default(1);
            $table->json('campos')->nullable(); // campos encontrados no modelo
            $table->boolean('ativo')->default(true);
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $this->perfis();
        $this->sementes();
    }

    private function criar(string $tabela, Closure $definicao): void
    {
        if (!Schema::hasTable($tabela)) {
            Schema::create($tabela, $definicao);
        }
    }

    /** Perfis da equipe jurídica (presidente e admin já existem) */
    private function perfis(): void
    {
        foreach (['advogado', 'estagiario', 'secretaria_juridica'] as $perfil) {
            Role::firstOrCreate(['name' => $perfil, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Tipos de caso iniciais (editáveis em Jurídico → Tipos de caso). Só se a tabela estiver vazia. */
    private function sementes(): void
    {
        if (DB::table('jur_tipos_caso')->exists()) {
            return;
        }
        $agora = now();
        $pessoais = ['Documento de identidade (RG ou CNH)', 'CPF', 'Comprovante de residência', 'Contracheque recente'];

        $tipos = [
            ['Ação coletiva', 'coletiva', [], []],
            ['Execução individual de ação coletiva', 'execucao',
                [['texto' => 'Você é associado desde quando?', 'tipo' => 'texto', 'obrigatoria' => false],
                 ['texto' => 'Está na ativa, na reserva ou reformado?', 'tipo' => 'opcoes', 'opcoes' => ['Ativa', 'Reserva', 'Reformado'], 'obrigatoria' => true]],
                array_merge($pessoais, ['Ficha de avaliação dos últimos 3 anos', 'Procuração assinada'])],
            ['Ação individual', 'individual',
                [['texto' => 'Descreva o problema em poucas palavras', 'tipo' => 'texto', 'obrigatoria' => true],
                 ['texto' => 'Já existe processo judicial ou administrativo sobre isso?', 'tipo' => 'sim_nao', 'obrigatoria' => true],
                 ['texto' => 'Quando o fato aconteceu?', 'tipo' => 'data', 'obrigatoria' => false]],
                array_merge($pessoais, ['Procuração assinada'])],
            ['Defesa administrativa ou disciplinar', 'administrativa',
                [['texto' => 'Qual o tipo de procedimento (sindicância, PAD, conselho de disciplina…)?', 'tipo' => 'texto', 'obrigatoria' => true],
                 ['texto' => 'Número do procedimento', 'tipo' => 'texto', 'obrigatoria' => false],
                 ['texto' => 'Data em que você foi notificado', 'tipo' => 'data', 'obrigatoria' => true],
                 ['texto' => 'Prazo para defesa informado na notificação', 'tipo' => 'texto', 'obrigatoria' => false]],
                array_merge($pessoais, ['Cópia da notificação ou portaria', 'Procuração assinada'])],
            ['Consulta ou parecer', 'consultiva',
                [['texto' => 'Qual a sua dúvida?', 'tipo' => 'texto', 'obrigatoria' => true]],
                []],
        ];

        foreach ($tipos as [$nome, $cat, $perguntas, $docs]) {
            DB::table('jur_tipos_caso')->insert([
                'nome' => $nome, 'categoria' => $cat,
                'perguntas' => json_encode($perguntas, JSON_UNESCAPED_UNICODE),
                'documentos_exigidos' => json_encode($docs, JSON_UNESCAPED_UNICODE),
                'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora,
            ]);
        }
    }

    public function down(): void
    {
        foreach (['jur_modelos', 'jur_andamentos', 'jur_assinaturas', 'jur_documentos', 'jur_triagens',
            'jur_caso_responsaveis', 'jur_caso_associado', 'jur_casos', 'jur_tipos_caso'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', function (Blueprint $t) {
            foreach (['oab', 'oab_uf'] as $c) {
                if (Schema::hasColumn('users', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
