<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** App no celular: aparelhos inscritos para receber notificação (Web Push) e a chave do associado para ligar/desligar */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_inscricoes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('endpoint', 700);
            $t->string('endpoint_hash', 64)->unique();
            $t->string('p256dh', 120);
            $t->string('auth', 60);
            $t->string('aparelho', 120)->nullable();
            $t->timestamp('ultimo_envio_em')->nullable();
            $t->unsignedSmallInteger('falhas')->default(0);
            $t->timestamps();
        });
        Schema::table('associados', fn (Blueprint $t) => $t->boolean('aviso_app')->default(true));
        Schema::table('notificacoes', fn (Blueprint $t) => $t->timestamp('app_em')->nullable());
    }

    public function down(): void
    {
        Schema::table('notificacoes', fn (Blueprint $t) => $t->dropColumn('app_em'));
        Schema::table('associados', fn (Blueprint $t) => $t->dropColumn('aviso_app'));
        Schema::dropIfExists('push_inscricoes');
    }
};
