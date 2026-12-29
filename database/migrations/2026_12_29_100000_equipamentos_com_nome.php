<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Equipamentos com nome: cada navegador que entra no sistema recebe uma marca própria (cookie); a Presidência
 * dá nome ao aparelho ("Computador da recepção") e/ou ao IP ("Internet da sede") e diz se é da ASPRA ou pessoal.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('equipamentos_acesso')) {
            Schema::create('equipamentos_acesso', function (Blueprint $t) {
                $t->id();
                $t->string('tipo', 10); // aparelho | ip
                $t->string('nome', 120);
                $t->boolean('da_aspra')->default(true);
                $t->string('marca_hash', 64)->nullable()->unique(); // aparelho: hash da marca do navegador
                $t->string('ip', 45)->nullable()->index();           // ip: endereço
                $t->string('observacao', 255)->nullable();
                $t->boolean('ativo')->default(true);
                $t->foreignId('cadastrado_por')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
            });
        }
        Schema::table('sessoes_acesso', function (Blueprint $t) {
            if (!Schema::hasColumn('sessoes_acesso', 'marca_hash')) {
                $t->string('marca_hash', 64)->nullable()->index();
            }
            if (!Schema::hasColumn('sessoes_acesso', 'equipamento_id')) {
                $t->unsignedBigInteger('equipamento_id')->nullable()->index();
                $t->unsignedBigInteger('rede_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('sessoes_acesso', fn (Blueprint $t) => $t->dropColumn(['marca_hash', 'equipamento_id', 'rede_id']));
        Schema::dropIfExists('equipamentos_acesso');
    }
};
