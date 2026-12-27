<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Atendimento por vídeo com profissional conveniado (psicóloga e outros) – 27/12/2026.
 * Só o profissional e o atendido (associado ou dependente) veem; a ASPRA vê apenas o número de atendimentos por mês,
 * sem nomes. Sem ata, relatório, votação ou gravação.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reunioes', function (Blueprint $t) {
            $t->foreignId('empresa_id')->nullable()->after('caso_id')->constrained('empresas')->nullOnDelete();
        });
        Schema::table('reuniao_participantes', function (Blueprint $t) {
            $t->string('parentesco', 50)->nullable()->after('nome'); // quando o atendido é dependente do associado
        });
    }

    public function down(): void
    {
        Schema::table('reuniao_participantes', fn (Blueprint $t) => $t->dropColumn('parentesco'));
        Schema::table('reunioes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('empresa_id');
        });
    }
};
