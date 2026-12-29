<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sinal de vida de quem atende: com o do associado, o sistema sabe quando a chamada ficou vazia */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_salas', fn (Blueprint $t) => $t->timestamp('visto_atendente_em')->nullable()->after('visto_associado_em'));
    }

    public function down(): void
    {
        Schema::table('video_salas', fn (Blueprint $t) => $t->dropColumn('visto_atendente_em'));
    }
};
