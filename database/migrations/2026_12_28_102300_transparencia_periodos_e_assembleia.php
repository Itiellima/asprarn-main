<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Transparência (25/12/2026): a Presidência escolhe os períodos que os associados podem ver
 * (mensal, trimestral, quadrimestral, semestral, anual – o do Estatuto – e mandato) e registra
 * as decisões das instâncias acima do Conselho Fiscal, com a ata:
 *  - Conselho Deliberativo: quando o Conselho Fiscal não aprova ou falta;
 *  - Assembleia Geral: instância máxima (contas do ano, do mandato ou de outro período).
 * Vale a decisão da instância mais alta: Assembleia Geral > Conselho Deliberativo > Conselho Fiscal.
 * Divulgação: o Tesoureiro pede a divulgação de um período aprovado e o Presidente dá o aval;
 * só então o associado vê as contas daquele período.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transparencia_config', function (Blueprint $t) {
            $t->id();
            $t->json('periodicidades');
            $t->foreignId('alterado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        DB::table('transparencia_config')->insert([
            'periodicidades' => json_encode(['mensal', 'bimestral', 'trimestral', 'quadrimestral', 'semestral', 'anual', 'mandato']),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::create('prestacao_decisoes_instancia', function (Blueprint $t) {
            $t->id();
            $t->string('instancia', 30);         // conselho_deliberativo | assembleia_geral
            $t->string('tipo', 20);              // periodo | anual | mandato
            $t->string('descricao', 150);        // ex.: "Mandato 2023–2026"
            $t->date('inicio');                  // primeiro mês do período (dia 1)
            $t->date('fim');                     // último mês do período (dia 1)
            $t->date('data_decisao');          // data da reunião ou da assembleia
            $t->string('resultado', 30);         // aprovada | aprovada_ressalvas | reprovada
            $t->text('observacao')->nullable();
            $t->string('ata_caminho')->nullable();
            $t->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['inicio', 'fim']);
        });

        Schema::create('transparencia_publicacoes', function (Blueprint $t) {
            $t->id();
            $t->string('periodicidade', 20);
            $t->string('nome', 150);             // ex.: "1º trimestre de 2027"
            $t->date('inicio');
            $t->date('fim');
            $t->string('status', 20)->default('aguardando_aval'); // aguardando_aval | publicada | recusada | suspensa
            $t->foreignId('pedido_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('pedido_em')->nullable();
            $t->foreignId('aval_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('aval_em')->nullable();
            $t->text('motivo')->nullable();      // da recusa ou da suspensão
            $t->timestamps();
            $t->index(['status', 'inicio', 'fim']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transparencia_publicacoes');
        Schema::dropIfExists('prestacao_decisoes_instancia');
        Schema::dropIfExists('transparencia_config');
    }
};
