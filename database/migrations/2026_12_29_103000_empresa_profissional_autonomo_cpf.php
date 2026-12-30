<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Conveniado pode ser profissional autônomo (psicóloga, por exemplo): CPF em vez de CNPJ e número do registro profissional */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('empresas', 'cpf')) {
            Schema::table('empresas', fn (Blueprint $t) => $t->string('cpf', 11)->nullable()->unique()->after('cnpj'));
        }
        // Registro profissional (ex.: CRP 17/12345 da psicóloga, OAB/RN 12.345)
        if (!Schema::hasColumn('empresas', 'registro_conselho')) {
            Schema::table('empresas', function (Blueprint $t) {
                $t->string('registro_conselho', 20)->nullable()->after('cpf');
                $t->string('registro_numero', 30)->nullable()->after('registro_conselho');
                $t->string('registro_uf', 2)->nullable()->after('registro_numero');
            });
        }
    }

    public function down(): void
    {
        $colunas = array_values(array_filter(['registro_conselho', 'registro_numero', 'registro_uf'], fn ($c) => Schema::hasColumn('empresas', $c)));
        if ($colunas) {
            Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn($colunas));
        }
        if (Schema::hasColumn('empresas', 'cpf')) {
            Schema::table('empresas', function (Blueprint $t) {
                $t->dropUnique(['cpf']);
                $t->dropColumn('cpf');
            });
        }
    }
};
