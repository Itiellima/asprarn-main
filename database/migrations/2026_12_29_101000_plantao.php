<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PLANTÃO: escala (montada ou assumida pelo botão), casos atendidos fora do expediente (vídeo, WhatsApp do
 * Plantão, telefone ou presencial) e distribuição manual depois do plantão a um advogado ou a um setor.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('plantao_escalas')) {
            Schema::create('plantao_escalas', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $t->dateTime('inicio');
                $t->dateTime('fim')->nullable();          // nulo = assumiu pelo botão e ainda não saiu
                $t->string('origem', 10)->default('escala'); // escala | botao
                $t->string('observacao', 255)->nullable();
                $t->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
                $t->index(['inicio', 'fim']);
            });
        }
        if (!Schema::hasTable('plantao_casos')) {
            Schema::create('plantao_casos', function (Blueprint $t) {
                $t->id();
                $t->unsignedSmallInteger('ano');
                $t->unsignedInteger('sequencial');
                $t->string('numero', 20)->unique(); // PLT-000001/2027
                $t->string('canal', 12);            // video | whatsapp | telefone | presencial
                $t->foreignId('associado_id')->nullable()->constrained('associados')->nullOnDelete();
                $t->string('nome', 150);
                $t->string('cpf', 11)->nullable();
                $t->string('telefone', 30)->nullable();
                $t->string('assunto', 200);
                $t->text('relato')->nullable();
                $t->text('providencias')->nullable();
                $t->boolean('urgente')->default(false);
                $t->dateTime('atendido_em');
                $t->foreignId('atendido_por')->nullable()->constrained('users')->nullOnDelete();
                $t->unsignedBigInteger('video_sala_id')->nullable()->index();
                $t->unsignedBigInteger('conversa_id')->nullable()->index();
                $t->string('status', 15)->default('aguardando'); // aguardando | distribuido | arquivado
                $t->string('destino_tipo', 10)->nullable();      // advogado | setor
                $t->foreignId('destino_user_id')->nullable()->constrained('users')->nullOnDelete();
                $t->foreignId('destino_unidade_id')->nullable()->constrained('protocolo_unidades')->nullOnDelete();
                $t->unsignedBigInteger('juridico_caso_id')->nullable();
                $t->unsignedBigInteger('protocolo_processo_id')->nullable();
                $t->text('despacho')->nullable();
                $t->foreignId('distribuido_por')->nullable()->constrained('users')->nullOnDelete();
                $t->dateTime('distribuido_em')->nullable();
                $t->timestamps();
                $t->unique(['ano', 'sequencial']);
            });
        }
        if (Schema::hasTable('protocolo_unidades') && !DB::table('protocolo_unidades')->where('sigla', 'PLANTAO')->exists()) {
            $d = ['sigla' => 'PLANTAO', 'nome' => 'Plantão', 'recebe_do_associado' => false, 'ativa' => true, 'created_at' => now(), 'updated_at' => now()];
            if (Schema::hasColumn('protocolo_unidades', 'tipo')) {
                $d['tipo'] = 'setor';
            }
            DB::table('protocolo_unidades')->insert($d);
        }
        if (Schema::hasTable('protocolo_tipos') && !DB::table('protocolo_tipos')->where('nome', 'Atendimento de plantão')->exists()) {
            DB::table('protocolo_tipos')->insert(['nome' => 'Atendimento de plantão', 'prazo_dias' => 5, 'associado_pode_abrir' => false,
                'nivel_acesso_padrao' => 'restrito', 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('plantao_casos');
        Schema::dropIfExists('plantao_escalas');
    }
};
