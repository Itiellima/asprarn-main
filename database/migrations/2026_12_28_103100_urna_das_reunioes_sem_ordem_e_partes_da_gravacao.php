<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * O mesmo ajuste feito nas transmissões (2026_12_28_102750), agora nas reuniões por vídeo:
 * 1) Votação secreta: a urna deixa de ter número em sequência, que ligava cada escolha à ordem de quem votou.
 * 2) Gravação guardada em partes no SeaweedFS (bucket "documentos"), não no disco do contêiner.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->recriarUrna(fn (Blueprint $t) => $t->uuid('id')->primary(), fn () => ['id' => (string) Str::uuid()]); // UUID v4: nunca usar sequência, UUID ordenado ou data
        Schema::table('reunioes', fn (Blueprint $t) => $t->unsignedInteger('gravacao_partes')->default(0)->after('gravacao_arquivo'));
    }

    public function down(): void
    {
        Schema::table('reunioes', fn (Blueprint $t) => $t->dropColumn('gravacao_partes'));
        $this->recriarUrna(fn (Blueprint $t) => $t->id(), fn () => []);
    }

    /** Os votos já guardados voltam embaralhados */
    private function recriarUrna(Closure $chave, Closure $id): void
    {
        $votos = DB::table('reuniao_urna')->get(['votacao_id', 'opcao'])->shuffle();
        Schema::drop('reuniao_urna');
        Schema::create('reuniao_urna', function (Blueprint $t) use ($chave) {
            $chave($t);
            $t->foreignId('votacao_id')->constrained('reuniao_votacoes')->cascadeOnDelete();
            $t->string('opcao', 200);
        });
        foreach ($votos as $v) {
            DB::table('reuniao_urna')->insert($id() + ['votacao_id' => $v->votacao_id, 'opcao' => $v->opcao]);
        }
    }
};
