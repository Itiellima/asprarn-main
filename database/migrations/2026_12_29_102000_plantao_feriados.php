<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Feriados e pontos facultativos a mais (ou a menos) no expediente da ASPRA, além dos que o sistema já conhece */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('plantao_feriados')) {
            Schema::create('plantao_feriados', function (Blueprint $t) {
                $t->id();
                $t->date('data')->unique();
                $t->string('nome', 120);
                $t->boolean('sem_expediente')->default(true); // false = a ASPRA trabalha neste dia (tira um feriado da lista)
                $t->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('plantao_feriados');
    }
};
