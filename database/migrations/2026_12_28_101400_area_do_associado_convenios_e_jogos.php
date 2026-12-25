<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Minha Página acolhedora (25/12/2026):
 * - pedido de atendimento feito pelo associado (a secretaria marca na agenda);
 * - convênios: serviços das empresas conveniadas (clínica, dentista, academia, exames...) por categoria/plano,
 *   guias de autorização e acesso da empresa conveniada só para confirmar as guias dela;
 * - espaço de jogos (quiz para adultos e jogo da memória para crianças) com pontuação.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('atendimento_pedidos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('associado_id')->index();
            $t->string('area', 30);                    // juridico | administrativo | financeiro | social | outro
            $t->string('modalidade', 15)->default('presencial');
            $t->string('para', 120)->nullable();       // dependente (nome e parentesco); vazio = o próprio associado
            $t->string('preferencia', 300)->nullable();// dias e turnos que prefere
            $t->string('assunto', 1000);
            $t->string('telefone', 30)->nullable();
            $t->string('status', 15)->default('pendente')->index(); // pendente | agendado | cancelado
            $t->foreignId('atendimento_id')->nullable();
            $t->foreignId('tratado_por')->nullable();
            $t->string('resposta', 500)->nullable();
            $t->timestamps();
        });

        Schema::table('empresas', function (Blueprint $t) {
            $t->boolean('convenio_ativo')->default(true);
            $t->string('descricao_publica', 500)->nullable(); // o que o associado vê sobre a empresa
        });

        Schema::create('convenio_servicos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->index();
            $t->string('nome', 150);
            $t->string('descricao', 500)->nullable();
            $t->decimal('valor_tabela', 10, 2)->nullable();      // preço normal
            $t->decimal('valor_associado', 10, 2)->nullable();   // preço para o associado (null = gratuito pelo convênio)
            $t->json('categorias')->nullable();                  // categorias de associado que têm direito (vazio = todas)
            $t->json('planos')->nullable();                      // planos que dão direito (vazio = qualquer)
            $t->boolean('dependentes')->default(true);           // vale para dependentes
            $t->boolean('exige_autorizacao')->default(false);    // a ASPRA autoriza cada guia (senão sai na hora)
            $t->boolean('exige_em_dia')->default(true);          // sem cobrança vencida há mais de 30 dias
            $t->unsignedSmallInteger('limite_mes')->nullable();  // guias por associado por mês
            $t->unsignedSmallInteger('validade_dias')->default(30);
            $t->boolean('ativo')->default(true);
            $t->timestamps();
        });

        Schema::create('convenio_guias', function (Blueprint $t) {
            $t->id();
            $t->string('codigo', 12)->unique();
            $t->foreignId('empresa_id')->index();
            $t->foreignId('servico_id')->index();
            $t->foreignId('associado_id')->index();
            $t->string('beneficiario', 150);           // nome de quem vai ser atendido
            $t->string('parentesco', 60)->nullable();  // vazio = titular
            $t->string('status', 15)->default('pendente')->index(); // pendente | autorizada | realizada | negada | cancelada
            $t->date('validade')->nullable();
            $t->decimal('valor', 10, 2)->nullable();
            $t->foreignId('decidido_por')->nullable();
            $t->timestamp('decidido_em')->nullable();
            $t->string('motivo', 300)->nullable();
            $t->timestamp('realizada_em')->nullable();
            $t->foreignId('realizada_por')->nullable();  // usuário da empresa conveniada
            $t->string('profissional', 150)->nullable();
            $t->string('observacao', 500)->nullable();
            $t->timestamps();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('empresa_id')->nullable()->index(); // usuário de empresa conveniada
        });

        Schema::create('jogo_perguntas', function (Blueprint $t) {
            $t->id();
            $t->string('publico', 10)->default('adulto'); // adulto | infantil
            $t->string('pergunta', 300);
            $t->json('opcoes');
            $t->unsignedTinyInteger('correta');
            $t->string('explicacao', 400)->nullable();
            $t->boolean('ativo')->default(true);
            $t->timestamps();
        });

        Schema::create('jogo_pontuacoes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->index();
            $t->string('jogo', 20);                 // quiz | quiz_infantil | memoria
            $t->unsignedInteger('pontos');
            $t->string('mes', 7)->index();          // AAAA-MM (ranking do mês)
            $t->timestamps();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->boolean('aparece_ranking')->default(true); // primeiro nome no ranking dos jogos
        });

        $agora = now();
        $perguntas = [
            ['adulto', 'Qual é a sigla da Associação dos Praças da Polícia Militar do RN?', ['ASPRA PM/RN', 'APM/RN', 'ASSPM/RN', 'PRAÇA/RN'], 0, 'ASPRA PM/RN: Associação dos Praças da Polícia Militar do Estado do Rio Grande do Norte.'],
            ['adulto', 'Quem pode votar nas assembleias e eleições da ASPRA, pelo Estatuto?', ['Qualquer pessoa', 'Associados efetivos em dia', 'Só a Diretoria', 'Só os dependentes'], 1, 'Votam os associados das categorias que votam (como os efetivos), em dia com suas obrigações.'],
            ['adulto', 'Onde o associado acompanha os processos que a ASPRA cuida para ele?', ['Só por telefone', 'Em Meus processos, na Minha Página', 'No jornal', 'Não é possível'], 1, 'Na Minha Página, em "Meus processos", com vara, última movimentação e decisões.'],
            ['adulto', 'Para usar um convênio (clínica, dentista, academia), o que o associado pede pelo sistema?', ['Uma guia de autorização', 'Um boleto', 'Uma procuração', 'Nada'], 0, 'A guia sai em "Convênios": a empresa confere o código e confirma o atendimento.'],
            ['adulto', 'Qual órgão da ASPRA analisa e vota a prestação de contas?', ['Assessoria de Imprensa', 'Conselho Fiscal', 'Departamento Jurídico', 'Regional'], 1, 'O Conselho Fiscal acompanha as contas e vota a prestação mensal.'],
            ['adulto', 'O que significa "reserva remunerada"?', ['Militar que pediu demissão', 'Militar inativo que ainda pode ser convocado', 'Aluno do curso de formação', 'Militar da ativa de férias'], 1, 'Na reserva remunerada o militar está inativo, mas pode ser convocado; o reformado não.'],
            ['infantil', 'Qual destas cores aparece na bandeira do Brasil?', ['Roxo', 'Verde', 'Rosa', 'Laranja'], 1, 'Verde, amarelo, azul e branco!'],
            ['infantil', 'Quem ajuda as pessoas quando há um incêndio?', ['O bombeiro', 'O padeiro', 'O carteiro', 'O pintor'], 0, 'O bombeiro militar apaga incêndios e salva vidas.'],
            ['infantil', 'O que devemos fazer antes de atravessar a rua?', ['Correr sem olhar', 'Olhar para os dois lados', 'Fechar os olhos', 'Pular'], 1, 'Olhe para os dois lados e use a faixa de pedestres.'],
            ['infantil', 'Qual é o número de emergência da Polícia Militar?', ['190', '123', '999', '000'], 0, '190 é o número da Polícia Militar. O dos Bombeiros é 193.'],
        ];
        foreach ($perguntas as [$pub, $p, $op, $c, $e]) {
            DB::table('jogo_perguntas')->insert(['publico' => $pub, 'pergunta' => $p, 'opcoes' => json_encode($op, JSON_UNESCAPED_UNICODE), 'correta' => $c, 'explicacao' => $e,
                'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora]);
        }
        Role::findOrCreate('conveniado', 'web');
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['empresa_id', 'aparece_ranking']));
        Schema::dropIfExists('jogo_pontuacoes');
        Schema::dropIfExists('jogo_perguntas');
        Schema::dropIfExists('convenio_guias');
        Schema::dropIfExists('convenio_servicos');
        Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn(['convenio_ativo', 'descricao_publica']));
        Schema::dropIfExists('atendimento_pedidos');
    }
};
