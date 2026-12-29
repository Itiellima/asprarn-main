<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Timbre dos documentos do Protocolo por setor (29/12/2026):
 * - modelo geral (brasão sem a balança) ou do Jurídico (brasão com a balança);
 * - nome do departamento abaixo do nome da Associação: o setor deixa marcado como padrão e pode desmarcar;
 *   em cada documento dá para mostrar ou não;
 * - cada setor salva e edita os contatos do rodapé (e-mails, telefones, Instagram).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('protocolo_unidades', function (Blueprint $t) {
            $t->string('timbre_brasao', 10)->default('geral');        // geral | juridico
            $t->string('timbre_departamento', 120)->nullable();       // vazio = nome do setor
            $t->boolean('timbre_mostrar_departamento')->default(true);
            $t->string('timbre_emails', 300)->nullable();             // vazio = e-mails gerais da ASPRA
            $t->string('timbre_telefones', 200)->nullable();          // vazio = telefone do administrativo
            $t->string('timbre_instagram', 100)->nullable();          // vazio = Instagram da ASPRA
            $t->boolean('timbre_mostrar_instagram')->default(true);   // o modelo do Jurídico sai sem o Instagram
        });
        Schema::table('protocolo_documentos', function (Blueprint $t) {
            $t->boolean('timbre_departamento')->nullable();           // null = segue o padrão do setor
        });

        DB::table('protocolo_unidades')->where('sigla', 'JUR')->update([
            'timbre_brasao' => 'juridico', 'timbre_departamento' => 'Departamento Jurídico',
            'timbre_emails' => 'juridicoasprarn@gmail.com', 'timbre_telefones' => '(84) 98102-3844', 'timbre_mostrar_instagram' => false,
        ]);
    }

    public function down(): void
    {
        Schema::table('protocolo_documentos', fn (Blueprint $t) => $t->dropColumn('timbre_departamento'));
        Schema::table('protocolo_unidades', fn (Blueprint $t) => $t->dropColumn(['timbre_brasao', 'timbre_departamento',
            'timbre_mostrar_departamento', 'timbre_emails', 'timbre_telefones', 'timbre_instagram', 'timbre_mostrar_instagram']));
    }
};
