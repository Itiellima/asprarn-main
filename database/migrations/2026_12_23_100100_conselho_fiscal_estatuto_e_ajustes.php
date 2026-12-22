<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Regras do Estatuto da ASPRA PM/RN para o Conselho Fiscal (arts. 41 a 44) e ajustes em mês fechado.
 *
 * - Cargo no Conselho: presidente (só vota no empate, art. 44), secretário e membros efetivos (votam),
 *   suplente convocado (vota no lugar de um efetivo, art. 41, §3º) e suplente (só acompanha).
 * - Ajuste: o tesoureiro ou o presidente da ASPRA libera, com motivo, a correção de um mês já enviado
 *   ao Conselho; tudo o que for alterado fica na auditoria e a prestação volta para nova análise.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Estatuto, art. 14, §5º: o Presidente do Conselho Deliberativo movimenta as finanças sozinho, com autonomia.
        // Pode ser a mesma pessoa do Presidente Executivo (um usuário com os dois perfis).
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'presidente_deliberativo', 'guard_name' => 'web']);

        if (!Schema::hasColumn('users', 'conselho_cargo')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('conselho_cargo', 30)->nullable()->after('regional_id');
            });
        }

        if (!Schema::hasColumn('folhas_consignacao', 'valor_repasse_atraso')) {
            Schema::table('folhas_consignacao', function (Blueprint $table) {
                // Secretarias com 100% retido: o governo atrasou o repasse (fica a receber, não é perda)
                $table->decimal('valor_repasse_atraso', 12, 2)->nullable()->after('valor_liquido');
            });
        }

        if (!Schema::hasColumn('prestacoes_contas', 'prazo_parecer')) {
            Schema::table('prestacoes_contas', function (Blueprint $table) {
                $table->date('prazo_parecer')->nullable()->after('enviado_em');          // art. 42, "b": 10 dias
                $table->date('prazo_regularizacao')->nullable()->after('concluido_em');  // art. 42, "c": pelo menos 15 dias
            });
        }

        if (!Schema::hasTable('prestacao_ajustes')) Schema::create('prestacao_ajustes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prestacao_id')->constrained('prestacoes_contas')->cascadeOnDelete();
            $table->text('motivo');
            $table->foreignId('liberado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('liberado_por_nome');
            $table->timestamp('liberado_em')->useCurrent();
            $table->foreignId('encerrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('encerrado_em')->nullable();
            $table->boolean('alterou_numeros')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prestacao_ajustes');

        Schema::table('prestacoes_contas', function (Blueprint $table) {
            $table->dropColumn(['prazo_parecer', 'prazo_regularizacao']);
        });

        if (Schema::hasColumn('folhas_consignacao', 'valor_repasse_atraso')) {
            Schema::table('folhas_consignacao', function (Blueprint $table) {
                $table->dropColumn('valor_repasse_atraso');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('conselho_cargo');
        });
    }
};
