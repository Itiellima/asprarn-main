<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4 – Assinaturas de documentos.
 *
 * - provedor "ruk": o PDF vai para a Ruk SiGN, que colhe as assinaturas por e-mail/WhatsApp;
 *   o sistema consulta a RUK periodicamente e guarda o PDF assinado quando concluir.
 * - provedor "govbr": cada signatário baixa o PDF, assina no assinador do gov.br e envia de volta.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('assinaturas_documentos')) Schema::create('assinaturas_documentos', function (Blueprint $table) {
            $table->id();
            $table->string('titulo');
            $table->text('descricao')->nullable();
            $table->string('provedor', 10); // ruk | govbr
            $table->string('status', 20)->default('rascunho');
            $table->nullableMorphs('origem'); // ex.: PrestacaoContas
            $table->string('arquivo_original');
            $table->string('hash_original', 64);
            $table->string('arquivo_assinado')->nullable();
            $table->string('arquivo_auditoria')->nullable();
            $table->string('hash_assinado', 64)->nullable();
            $table->boolean('seguir_ordem')->default(true);
            $table->boolean('certificado_ruk')->default(false);
            $table->string('verificacao', 30)->nullable(); // SELFIE | IDPHOTO | SELFIEWITHID | DIDITVERIFICATION
            $table->string('ruk_document_id')->nullable()->index();
            $table->unsignedInteger('ruk_etapa')->nullable();
            $table->unsignedTinyInteger('ruk_status')->nullable();
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('enviado_em')->nullable();
            $table->timestamp('concluido_em')->nullable();
            $table->timestamp('ultima_consulta_em')->nullable();
            $table->text('erro')->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('assinatura_signatarios')) Schema::create('assinatura_signatarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assinatura_documento_id')->constrained('assinaturas_documentos')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nome');
            $table->string('email')->nullable();
            $table->string('telefone', 20)->nullable();
            $table->string('papel', 10)->default('SIGNER'); // SIGNER | WITNESS | APPROVER
            $table->unsignedSmallInteger('ordem')->default(1);
            $table->boolean('whatsapp')->default(false);
            $table->boolean('usar_certificado')->default(false);
            $table->timestamp('assinado_em')->nullable();
            $table->string('arquivo_govbr')->nullable();
            $table->string('hash_govbr', 64)->nullable();
            $table->foreignId('enviado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assinatura_signatarios');
        Schema::dropIfExists('assinaturas_documentos');
    }
};
