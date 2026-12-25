<?php

use App\Support\Opcoes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Listas do sistema editáveis pela ASPRA (Administração → Cadastros do sistema), decisão do presidente em 25/12/2026 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('listas_opcoes')) {
            Schema::create('listas_opcoes', function (Blueprint $t) {
                $t->id();
                $t->string('lista', 40);
                $t->string('chave', 60);
                $t->string('rotulo', 150);
                $t->unsignedSmallInteger('ordem')->default(100);
                $t->boolean('ativo')->default(true);
                $t->boolean('fixo')->default(false);
                $t->json('extra')->nullable();
                $t->timestamps();
                $t->unique(['lista', 'chave']);
            });
        }

        $agora = now();
        foreach (Opcoes::catalogo() as $lista => [, , , $padrao]) {
            $ordem = 0;
            foreach ($padrao as $chave => $rotulo) {
                $ordem += 10;
                if (!DB::table('listas_opcoes')->where('lista', $lista)->where('chave', $chave)->exists()) {
                    DB::table('listas_opcoes')->insert([
                        'lista' => $lista, 'chave' => $chave, 'rotulo' => $rotulo, 'ordem' => $ordem, 'ativo' => true,
                        'fixo' => in_array($chave, Opcoes::FIXAS[$lista] ?? [], true),
                        'extra' => isset(Opcoes::EXTRAS[$lista][$chave]) ? json_encode(Opcoes::EXTRAS[$lista][$chave]) : null,
                        'created_at' => $agora, 'updated_at' => $agora,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('listas_opcoes');
    }
};
