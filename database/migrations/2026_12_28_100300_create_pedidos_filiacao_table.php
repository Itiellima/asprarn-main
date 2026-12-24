<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Filiação pelo site passa pela autorização do presidente (ou de quem ele delegar), decisão de 24/12/2026.
 * O pedido guarda o formulário (criptografado); o associado e o login só nascem quando o pedido é autorizado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pedidos_filiacao')) {
            return;
        }
        Schema::create('pedidos_filiacao', function (Blueprint $t) {
            $t->id();
            $t->string('nome');
            $t->string('cpf', 14)->index();
            $t->string('email')->index();
            $t->text('dados'); // formulário completo, criptografado (dados pessoais e bancários)
            $t->string('foto_path')->nullable();
            $t->string('status', 20)->default('pendente')->index(); // pendente | autorizado | recusado
            $t->foreignId('associado_id')->nullable()->constrained('associados')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pedidos_filiacao');
    }
};
