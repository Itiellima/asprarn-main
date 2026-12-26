<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * 1) Votação secreta: a urna deixa de ter número em sequência. Com ele, a 1ª escolha da urna era a do 1º votante
 *    da lista. Agora cada linha tem uma chave aleatória, que também define a ordem em que fica guardada.
 * 2) Gravação do videoatendimento: guardada em partes no SeaweedFS (bucket "documentos"), não no disco do contêiner.
 */
return new class extends Migration
{
    public function up(): void
    {
        $votos = Schema::hasTable('transmissao_urna') ? DB::table('transmissao_urna')->get(['votacao_id', 'opcao'])->shuffle() : collect();
        Schema::dropIfExists('transmissao_urna');
        Schema::create('transmissao_urna', function (Blueprint $t) {
            $t->uuid('id')->primary(); // UUID v4 (aleatório). Nunca usar número em sequência, UUID ordenado ou data aqui
            $t->foreignId('votacao_id')->constrained('transmissao_votacoes')->cascadeOnDelete();
            $t->string('opcao', 200);
        });
        foreach ($votos as $v) {
            DB::table('transmissao_urna')->insert(['id' => (string) Str::uuid(), 'votacao_id' => $v->votacao_id, 'opcao' => $v->opcao]);
        }

        Schema::table('video_salas', fn (Blueprint $t) => $t->unsignedInteger('gravacao_partes')->default(0)->after('gravacao_arquivo'));
    }

    public function down(): void
    {
        Schema::table('video_salas', fn (Blueprint $t) => $t->dropColumn('gravacao_partes'));

        $votos = DB::table('transmissao_urna')->get(['votacao_id', 'opcao'])->shuffle();
        Schema::drop('transmissao_urna');
        Schema::create('transmissao_urna', function (Blueprint $t) {
            $t->id();
            $t->foreignId('votacao_id')->constrained('transmissao_votacoes')->cascadeOnDelete();
            $t->string('opcao', 200);
        });
        foreach ($votos as $v) {
            DB::table('transmissao_urna')->insert(['votacao_id' => $v->votacao_id, 'opcao' => $v->opcao]);
        }
    }
};
