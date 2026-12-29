<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Fotos, documentos e áudios do atendimento por WhatsApp, guardados por prazo */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wpp_mensagens', function (Blueprint $t) {
            $t->string('arquivo_caminho')->nullable()->after('midia_tipo'); // no disco "documentos" (privado)
            $t->string('arquivo_nome', 200)->nullable()->after('arquivo_caminho');
            $t->string('arquivo_mime', 100)->nullable()->after('arquivo_nome');
            $t->string('arquivo_tipo', 10)->nullable()->after('arquivo_mime'); // imagem | audio | documento
            $t->unsignedInteger('arquivo_bytes')->nullable()->after('arquivo_tipo');
            $t->string('arquivo_aviso', 160)->nullable()->after('arquivo_bytes'); // por que o arquivo não veio
            $t->timestamp('arquivo_guardado_em')->nullable()->after('arquivo_aviso'); // fora da limpeza por prazo
            $t->foreignId('arquivo_guardado_por')->nullable()->after('arquivo_guardado_em')->constrained('users')->nullOnDelete();
            $t->timestamp('arquivo_removido_em')->nullable()->after('arquivo_guardado_por');
        });

        Schema::create('wpp_config', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('arquivos_dias')->nullable(); // depois de encerrado; vazio = não apaga
            $t->timestamps();
        });
        DB::table('wpp_config')->insert(['arquivos_dias' => 90, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('wpp_config');
        Schema::table('wpp_mensagens', fn (Blueprint $t) => $t->dropConstrainedForeignId('arquivo_guardado_por'));
        Schema::table('wpp_mensagens', fn (Blueprint $t) => $t->dropColumn(['arquivo_caminho', 'arquivo_nome', 'arquivo_mime', 'arquivo_tipo',
            'arquivo_bytes', 'arquivo_aviso', 'arquivo_guardado_em', 'arquivo_removido_em']));
    }
};
