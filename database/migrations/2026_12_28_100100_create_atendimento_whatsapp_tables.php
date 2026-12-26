<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Atendimento aos associados pelo WhatsApp, dentro do sistema (presidente, 24/12/2026).
 *
 * - wpp_canais: cada número de WhatsApp da ASPRA (ADM, Jurídico, Financeiro, Plantão Jurídico, outros),
 *   com a "instância" que o n8n/Evolution usa para enviar por aquele número;
 * - wpp_filas: setores que atendem (cada um com seus atendentes); cada número oferece no menu os seus setores;
 * - wpp_conversas e wpp_mensagens: o atendimento, do robô de boas-vindas ao encerramento.
 * Reexecutável.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->criar('wpp_canais', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 60);                 // ex.: ADM, Jurídico, Financeiro, Plantão Jurídico
            $t->string('numero', 20)->nullable();    // só para exibir (55 84 9....)
            $t->string('instancia', 60)->unique();   // nome da instância no n8n/Evolution
            $t->text('boas_vindas')->nullable();     // se vazio, usa o texto padrão (que avisa que é sistema)
            $t->text('fora_do_horario')->nullable();
            $t->time('hora_inicio')->nullable();
            $t->time('hora_fim')->nullable();
            $t->string('dias', 20)->default('1,2,3,4,5'); // 1 = segunda ... 7 = domingo
            $t->boolean('padrao')->default(false);   // número dos avisos automáticos do sistema (ex.: Protocolo)
            $t->boolean('ativo')->default(true);
            $t->timestamps();
        });

        $this->criar('wpp_filas', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 80);
            $t->string('descricao', 255)->nullable(); // aparece no menu do robô
            $t->boolean('ativa')->default(true);
            $t->timestamps();
        });

        // Setores que cada número oferece no menu, com o número da opção
        $this->criar('wpp_canal_fila', function (Blueprint $t) {
            $t->foreignId('canal_id')->constrained('wpp_canais')->cascadeOnDelete();
            $t->foreignId('fila_id')->constrained('wpp_filas')->cascadeOnDelete();
            $t->unsignedTinyInteger('opcao');
            $t->primary(['canal_id', 'fila_id']);
        });

        $this->criar('wpp_fila_user', function (Blueprint $t) {
            $t->foreignId('fila_id')->constrained('wpp_filas')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->primary(['fila_id', 'user_id']);
        });

        $this->criar('wpp_conversas', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('ano');
            $t->unsignedInteger('sequencial');
            $t->string('numero', 20)->unique(); // ATD-000001/2027
            $t->foreignId('canal_id')->constrained('wpp_canais')->cascadeOnDelete();
            $t->foreignId('fila_id')->nullable()->constrained('wpp_filas')->nullOnDelete();
            $t->string('telefone', 20);
            $t->string('nome_contato')->nullable();
            $t->foreignId('associado_id')->nullable()->constrained('associados')->nullOnDelete();
            $t->string('status', 15)->default('robo'); // robo | fila | atendimento | encerrada
            $t->foreignId('atendente_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('assumida_em')->nullable();
            $t->timestamp('encerrada_em')->nullable();
            $t->foreignId('encerrada_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('ultima_mensagem_em')->nullable();
            $t->timestamp('ultima_leitura_em')->nullable(); // do atendente: para marcar mensagens novas
            $t->timestamps();
            $t->unique(['ano', 'sequencial']);
            $t->index(['canal_id', 'telefone', 'status']);
            $t->index(['status', 'fila_id']);
        });

        $this->criar('wpp_mensagens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversa_id')->constrained('wpp_conversas')->cascadeOnDelete();
            $t->string('direcao', 10); // entrada | saida | nota (interna) | sistema (registro)
            $t->text('texto')->nullable();
            $t->string('midia_url', 500)->nullable();
            $t->string('midia_tipo', 30)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('autor_nome', 120)->nullable(); // nome que o associado viu (atendente ou "Atendimento automático")
            $t->string('externo_id', 120)->nullable()->index(); // id da mensagem no WhatsApp (evita duplicar)
            $t->string('envio', 10)->nullable(); // pendente | enviada | falhou (só saída)
            $t->timestamp('enviada_em')->nullable();
            $t->timestamps();
        });

        // Setores iniciais (editáveis). Os números entram em Atendimento → Configurar, com a instância do n8n.
        if (!DB::table('wpp_filas')->exists()) {
            $agora = now();
            foreach ([
                ['Atendimento geral', 'Cadastro, carteirinha, benefícios e informações'],
                ['Financeiro', 'Mensalidades, pagamentos e descontos'],
                ['Jurídico', 'Processos e orientação jurídica'],
                ['Plantão jurídico', 'Urgência: prisão, flagrante, ocorrência em serviço'],
                ['Protocolo', 'Acompanhar um requerimento ou processo'],
            ] as [$nome, $descricao]) {
                DB::table('wpp_filas')->insert(['nome' => $nome, 'descricao' => $descricao, 'ativa' => true, 'created_at' => $agora, 'updated_at' => $agora]);
            }
            // O número da administração já usado nos avisos (instância AspraAdm), com todos os setores no menu
            if (!DB::table('wpp_canais')->exists()) {
                $canal = DB::table('wpp_canais')->insertGetId(['nome' => 'ADM', 'instancia' => 'AspraAdm', 'padrao' => true, 'ativo' => true,
                    'hora_inicio' => '08:00', 'hora_fim' => '16:00', 'dias' => '1,2,3,4,5', 'created_at' => $agora, 'updated_at' => $agora]);
                foreach (DB::table('wpp_filas')->orderBy('id')->pluck('id') as $i => $fila) {
                    DB::table('wpp_canal_fila')->insert(['canal_id' => $canal, 'fila_id' => $fila, 'opcao' => $i + 1]);
                }
            }
        }
    }

    public function down(): void
    {
        foreach (['wpp_mensagens', 'wpp_conversas', 'wpp_fila_user', 'wpp_canal_fila', 'wpp_filas', 'wpp_canais'] as $t) {
            Schema::dropIfExists($t);
        }
    }

    private function criar(string $tabela, \Closure $definicao): void
    {
        if (!Schema::hasTable($tabela)) {
            Schema::create($tabela, $definicao);
        }
    }
};
