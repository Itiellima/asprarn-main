<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Votação ASPRA: eleições (chapas), regionais, deliberações da Diretoria/Conselhos e consultas aos associados.
 *
 * Usa as tabelas da ASPRA (associados, regionais, diretorias, pagamentos). Não há cópia de associados.
 *
 * Sigilo do voto: "vot_eleitores" diz QUEM votou e "vot_votos" diz EM QUEM, sem ligação entre as duas
 * (o voto não guarda o eleitor nem a hora; a chave é aleatória). Só nas deliberações com voto aberto
 * o voto de cada membro fica em "vot_votos_nominais", para constar em ata.
 *
 * Idempotente (hasTable/hasColumn), como as outras migrations do sistema.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Estatuto: só o associado EFETIVO vota (beneméritos, honorários e alunos não votam; viúvas(os) efetivas(os) votam).
        // Todos começam como efetivo; a secretaria corrige as exceções na ficha do associado.
        if (!Schema::hasColumn('associados', 'categoria')) {
            Schema::table('associados', function (Blueprint $table) {
                $table->string('categoria', 20)->default('efetivo')->after('dt_inclusao');
            });
        }

        $this->criar('vot_pleitos', function (Blueprint $table) {
            $table->id();
            $table->string('titulo');
            $table->string('tipo', 15); // eleicao | regional | deliberacao | consulta
            $table->text('descricao')->nullable();
            // Deliberação: os membros ativos desta diretoria/conselho votam
            $table->foreignId('diretoria_id')->nullable()->constrained('diretorias')->nullOnDelete();
            $table->dateTime('inicio');
            $table->dateTime('fim');
            $table->boolean('voto_aberto')->default(false); // só deliberações: voto nominal, para a ata
            $table->boolean('permite_branco')->default(true);
            $table->boolean('permite_nulo')->default(true);
            // Quite = mensalidade paga em todos os meses de (referência - meses + 1) até a referência
            $table->boolean('exige_quite')->default(true);
            $table->date('quite_referencia')->nullable();
            $table->unsignedTinyInteger('quite_meses')->default(3);
            $table->json('comissao')->nullable(); // nomes da Comissão Eleitoral / mesa, como saem no resultado
            $table->string('local')->default('Natal');
            $table->timestamp('zeresima_em')->nullable(); // depois dela, nada mais muda
            $table->string('zeresima_hash', 64)->nullable();
            $table->timestamp('encerrado_em')->nullable();
            $table->timestamp('apurado_em')->nullable();
            $table->json('resultado')->nullable();
            $table->timestamp('cancelado_em')->nullable();
            $table->text('cancelado_motivo')->nullable();
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Cédula: na eleição geral, uma; nas regionais, uma por regional; na deliberação/consulta, a pergunta
        $this->criar('vot_cedulas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pleito_id')->constrained('vot_pleitos')->cascadeOnDelete();
            $table->string('titulo');
            $table->foreignId('regional_id')->nullable()->constrained('regionais')->nullOnDelete();
            $table->unsignedSmallInteger('ordem')->default(0);
            $table->timestamps();
        });

        $this->criar('vot_opcoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cedula_id')->constrained('vot_cedulas')->cascadeOnDelete();
            $table->string('numero', 10)->nullable();
            $table->string('nome');
            $table->text('detalhes')->nullable(); // membros da chapa e cargos
            $table->string('foto')->nullable();   // disco "documentos", pasta votacao/
            // Candidato ou cabeça de chapa: serve para o desempate do Estatuto (art. 76, § 6º)
            $table->foreignId('associado_id')->nullable()->constrained('associados')->nullOnDelete();
            $table->unsignedSmallInteger('ordem')->default(0);
            $table->timestamps();
        });

        // Folha de votação (colégio eleitoral): quem pode votar e se já votou (nunca em quem)
        $this->criar('vot_eleitores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pleito_id')->constrained('vot_pleitos')->cascadeOnDelete();
            $table->foreignId('associado_id')->constrained('associados')->cascadeOnDelete();
            $table->foreignId('cedula_id')->nullable()->constrained('vot_cedulas')->nullOnDelete();
            // Inclusão feita pela Comissão fora da regra automática (ex.: filiado há menos meses que a regra de quite)
            $table->string('incluido_motivo', 500)->nullable();
            $table->foreignId('incluido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('codigo_hash', 64)->nullable(); // código de acesso para quem não usa a área do associado
            $table->timestamp('codigo_gerado_em')->nullable();
            $table->timestamp('votou_em')->nullable(); // só o dia (00:00), para a hora não ligar eleitor e voto
            $table->string('comprovante', 20)->nullable()->unique();
            $table->unique(['pleito_id', 'associado_id']);
        });

        // Votos secretos: sem eleitor, sem hora e sem ordem (chave aleatória)
        $this->criar('vot_votos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('pleito_id')->constrained('vot_pleitos')->cascadeOnDelete();
            $table->foreignId('cedula_id')->constrained('vot_cedulas')->cascadeOnDelete();
            $table->foreignId('opcao_id')->nullable()->constrained('vot_opcoes')->nullOnDelete();
            $table->string('especial', 10)->nullable(); // branco | nulo
            $table->string('hash', 64); // selo HMAC do voto: alteração fora do sistema bloqueia a apuração
            $table->index(['pleito_id', 'cedula_id']);
        });

        $this->criar('vot_votos_nominais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pleito_id')->constrained('vot_pleitos')->cascadeOnDelete();
            $table->foreignId('associado_id')->constrained('associados')->cascadeOnDelete();
            $table->foreignId('opcao_id')->nullable()->constrained('vot_opcoes')->nullOnDelete();
            $table->string('especial', 10)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['pleito_id', 'associado_id']);
        });

        Role::findOrCreate('comissao_eleitoral', 'web');
        app()['cache']->forget('spatie.permission.cache');
    }

    public function down(): void
    {
        foreach (['vot_votos_nominais', 'vot_votos', 'vot_eleitores', 'vot_opcoes', 'vot_cedulas', 'vot_pleitos'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasColumn('associados', 'categoria')) {
            Schema::table('associados', fn (Blueprint $table) => $table->dropColumn('categoria'));
        }
        DB::table('roles')->where('name', 'comissao_eleitoral')->delete();
        app()['cache']->forget('spatie.permission.cache');
    }

    private function criar(string $tabela, Closure $definicao): void
    {
        if (!Schema::hasTable($tabela)) {
            Schema::create($tabela, $definicao);
        }
    }
};
