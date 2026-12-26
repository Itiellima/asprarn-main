<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Jurídico informa" (25/12/2026): vídeos, avisos, divulgações dos trabalhos do setor e orientações aos associados.
 * A equipe jurídica escreve; o(a) Coordenador(a) Jurídico(a) ou a Presidência aprova e publica.
 * Aparece na Minha Página; marcada como aberta, também no site público; ao publicar, pode avisar os associados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('juridico_publicacoes', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 20);                    // video | aviso | divulgacao | orientacao
            $t->string('titulo', 200);
            $t->text('texto')->nullable();
            $t->string('link_video', 500)->nullable(); // YouTube ou outra plataforma
            $t->string('link', 500)->nullable();       // link de apoio (cartilha, notícia, decisão...)
            $t->boolean('aberta')->default(false);     // também no site público
            $t->boolean('fixada')->default(false);     // fica no alto da lista
            $t->string('status', 20)->default('rascunho'); // rascunho | aguardando | publicada | recusada | arquivada
            $t->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('aprovado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('publicada_em')->nullable();
            $t->timestamp('avisados_em')->nullable();
            $t->unsignedInteger('avisados')->default(0);
            $t->text('motivo')->nullable();             // da recusa ou do arquivamento
            $t->timestamps();
            $t->index(['status', 'publicada_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('juridico_publicacoes');
    }
};
