<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reuniões por vídeo fechadas, com convidados escolhidos (27/12/2026):
 * Diretoria/Conselhos, setor/regional, administrativa, convênio e Jurídico (ligada ao caso, com o sigilo do caso).
 * - até 6 pessoas: vídeo direto entre os navegadores, dentro do próprio sistema;
 * - reunião ampla (até 20): servidor de vídeo próprio da ASPRA (VIDEO_SERVIDOR_REUNIOES) ou link externo (Meet/Zoom);
 * - convidado de fora entra com nome, CPF e código individual e aguarda na sala de espera;
 * - presença com aviso prévio, votação nominal ou secreta, ata e relatório com código de conferência;
 * - gravação só se todos os presentes concordarem (desligada por padrão no Jurídico).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reunioes', function (Blueprint $t) {
            $t->id();
            $t->string('codigo', 24)->unique();                     // endereço da sala (/reuniao/{codigo})
            $t->string('titulo', 200);
            $t->string('tipo', 20)->index();                        // diretoria | setor | convenio | juridico
            $t->text('pauta')->nullable();
            $t->foreignId('unidade_id')->nullable()->constrained('protocolo_unidades')->nullOnDelete();
            $t->foreignId('regional_id')->nullable()->constrained('regionais')->nullOnDelete();
            $t->foreignId('caso_id')->nullable()->constrained('jur_casos')->nullOnDelete();
            $t->timestamp('inicio_previsto')->nullable();
            $t->string('modo', 10)->default('sistema');             // sistema (até 6) | ampla (até 20)
            $t->string('link_externo', 500)->nullable();            // Meet/Zoom, enquanto não houver servidor próprio
            $t->boolean('gravacao_permitida')->default(false);
            $t->string('gravacao', 12)->default('nao');             // nao | pedida | gravando | gravada | recusada
            $t->string('gravacao_arquivo')->nullable();
            $t->unsignedBigInteger('gravacao_bytes')->default(0);
            $t->string('status', 12)->default('agendada')->index();  // agendada | aberta | encerrada | cancelada
            $t->longText('ata')->nullable();
            $t->foreignId('criada_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('aberta_em')->nullable();
            $t->timestamp('encerrada_em')->nullable();
            $t->string('codigo_relatorio', 12)->nullable()->unique();
            $t->timestamp('relatorio_em')->nullable();
            $t->foreignId('relatorio_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('reuniao_participantes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reuniao_id')->constrained('reunioes')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // usuário do sistema
            $t->boolean('externo')->default(false);                 // convidado de fora (sem conta)
            $t->string('papel', 15)->default('participante');       // organizador | participante
            $t->string('nome', 200);                                 // nome do convite
            $t->string('nome_informado', 200)->nullable();          // nome digitado na entrada (convidado de fora)
            $t->string('cpf', 11)->nullable();                       // só números
            $t->boolean('cpf_previo')->default(false);              // o organizador já informou o CPF no convite
            $t->string('telefone', 20)->nullable();
            $t->string('codigo_convite', 12)->nullable()->unique();  // código individual do convidado de fora
            $t->string('status', 12)->default('convidado')->index(); // convidado | espera | admitido | recusado | removido
            $t->timestamp('ciente_em')->nullable();                  // aceitou o aviso de registro (e de gravação, se houver)
            $t->boolean('aceitou_gravacao')->nullable();
            $t->timestamp('entrou_em')->nullable();
            $t->timestamp('saiu_em')->nullable();
            $t->timestamp('visto_em')->nullable();
            $t->unsignedInteger('segundos')->default(0);
            $t->string('codigo_presenca', 12)->nullable()->unique();
            $t->string('ip', 45)->nullable();
            $t->timestamps();
            $t->unique(['reuniao_id', 'user_id']);
        });

        Schema::create('reuniao_sinais', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reuniao_id')->constrained('reunioes')->cascadeOnDelete();
            $t->foreignId('de_id')->constrained('reuniao_participantes')->cascadeOnDelete();
            $t->foreignId('para_id')->nullable()->constrained('reuniao_participantes')->cascadeOnDelete(); // null = todos
            $t->string('tipo', 20);                                  // pronto | oferta | resposta | ice | sair
            $t->longText('dados')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['reuniao_id', 'id']);
        });

        Schema::create('reuniao_votacoes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reuniao_id')->constrained('reunioes')->cascadeOnDelete();
            $t->string('pergunta', 500);
            $t->json('opcoes');
            $t->string('modo', 10)->default('nominal');              // nominal | secreto
            $t->string('status', 12)->default('aberta');             // aberta | encerrada
            $t->foreignId('criada_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('aberta_em')->nullable();
            $t->timestamp('encerrada_em')->nullable();
            $t->timestamps();
        });

        Schema::create('reuniao_votos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('votacao_id')->constrained('reuniao_votacoes')->cascadeOnDelete();
            $t->foreignId('participante_id')->constrained('reuniao_participantes')->cascadeOnDelete();
            $t->string('opcao', 200)->nullable();                    // na secreta fica vazio (o voto vai para a urna)
            $t->string('codigo', 12)->unique();
            $t->timestamp('votado_em');
            $t->unique(['votacao_id', 'participante_id']);
        });

        Schema::create('reuniao_urna', function (Blueprint $t) {
            $t->id();
            $t->foreignId('votacao_id')->constrained('reuniao_votacoes')->cascadeOnDelete();
            $t->string('opcao', 200);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reuniao_urna');
        Schema::dropIfExists('reuniao_votos');
        Schema::dropIfExists('reuniao_votacoes');
        Schema::dropIfExists('reuniao_sinais');
        Schema::dropIfExists('reuniao_participantes');
        Schema::dropIfExists('reunioes');
    }
};
