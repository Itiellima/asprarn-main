<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Chat do site: o visitante informa nome e CPF (quem está logado não precisa: o sistema já sabe quem é) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wpp_conversas', fn (Blueprint $t) => $t->string('cpf_contato', 11)->nullable()->after('email_contato'));
    }

    public function down(): void
    {
        Schema::table('wpp_conversas', fn (Blueprint $t) => $t->dropColumn('cpf_contato'));
    }
};
