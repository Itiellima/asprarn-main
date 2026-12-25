<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1) Videoatendimento (jurídico, administrativo e convênios): sala de espera com posição na fila,
 *    chamada de vídeo leve direto entre os navegadores (WebRTC), modo "internet fraca" e gravação
 *    com o consentimento do associado.
 * 2) Transmissões ao vivo (assembleias, reuniões, movimentos), com gravação e lista de presença.
 * 3) Posição na fila também no WhatsApp e no chat do site.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_salas', function (Blueprint $t) {
            $t->id();
            $t->string('codigo', 24)->unique();
            $t->string('area', 20)->index();                   // juridico | administrativo | convenios
            $t->foreignId('associado_id')->nullable()->index();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // associado que entrou
            $t->foreignId('atendente_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('convidado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->string('assunto', 300)->nullable();
            $t->string('status', 15)->default('espera')->index(); // espera | chamando | em_andamento | encerrada | cancelada
            $t->timestamp('entrou_espera_em')->nullable();
            $t->timestamp('visto_associado_em')->nullable();   // sinal de vida da sala de espera (quem fechou a página sai da fila)
            $t->timestamp('iniciada_em')->nullable();
            $t->timestamp('encerrada_em')->nullable();
            $t->string('gravacao', 15)->default('nao');         // nao | pedida | aceita | recusada | gravando | gravada
            $t->timestamp('consentimento_em')->nullable();
            $t->string('gravacao_arquivo')->nullable();
            $t->unsignedBigInteger('gravacao_bytes')->default(0);
            $t->text('anotacoes')->nullable();                 // anotações do atendente (internas)
            $t->timestamps();
        });

        Schema::create('video_sinais', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sala_id')->constrained('video_salas')->cascadeOnDelete();
            $t->string('de', 10);                               // atendente | associado
            $t->string('tipo', 20);                             // oferta | resposta | ice | sair | gravar | consentimento
            $t->mediumText('dados')->nullable();
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('transmissoes', function (Blueprint $t) {
            $t->id();
            $t->string('titulo', 200);
            $t->text('descricao')->nullable();
            $t->string('tipo', 20)->default('assembleia');      // assembleia | reuniao | movimento | outro
            $t->string('publico', 12)->default('associados');   // associados (só logados) | aberto (página pública)
            $t->dateTime('inicio_previsto');
            $t->string('status', 12)->default('agendada');      // agendada | ao_vivo | encerrada | cancelada
            $t->string('link_ao_vivo', 500)->nullable();        // YouTube (não listado) ou outra plataforma
            $t->string('link_gravacao', 500)->nullable();
            $t->boolean('lista_presenca')->default(true);
            $t->foreignId('criada_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('transmissao_presencas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('transmissao_id')->constrained('transmissoes')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('associado_id')->nullable();
            $t->timestamp('entrou_em');
            $t->timestamp('visto_em');
            $t->unique(['transmissao_id', 'user_id']);
        });

        Schema::table('wpp_conversas', fn (Blueprint $t) => $t->timestamp('na_fila_desde')->nullable());
        DB::table('wpp_conversas')->where('status', 'fila')->update(['na_fila_desde' => DB::raw('ultima_mensagem_em')]);
    }

    public function down(): void
    {
        Schema::table('wpp_conversas', fn (Blueprint $t) => $t->dropColumn('na_fila_desde'));
        Schema::dropIfExists('transmissao_presencas');
        Schema::dropIfExists('transmissoes');
        Schema::dropIfExists('video_sinais');
        Schema::dropIfExists('video_salas');
    }
};
