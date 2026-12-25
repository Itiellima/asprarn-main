<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Documentos do associado criados pela própria ASPRA: texto (modelo) escrito na tela, com campos que o sistema preenche */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documentos_associado_tipos', function (Blueprint $t) {
            $t->longText('modelo')->nullable()->after('descricao');
            $t->boolean('do_sistema')->default(false)->after('modelo'); // tem tela própria de impressão (os 10 iniciais)
        });
        DB::table('documentos_associado_tipos')->update(['do_sistema' => true]);
    }

    public function down(): void
    {
        Schema::table('documentos_associado_tipos', fn (Blueprint $t) => $t->dropColumn(['modelo', 'do_sistema']));
    }
};
