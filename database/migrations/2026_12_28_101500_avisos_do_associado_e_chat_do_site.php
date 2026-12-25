<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1) Por onde o associado recebe os avisos: sempre no sistema; WhatsApp e e-mail ligam/desligam,
 *    e as divulgações (eventos, campanhas, convênios) também. Marca o próprio associado ou a equipe.
 * 2) Chat do site: visitante (sem login) ou associado logado conversa com a equipe pelo mesmo
 *    atendimento do WhatsApp (setores, atendente identificado, transferência). Canal do tipo "site".
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->semModoEstrito(fn () => Schema::table('associados', function (Blueprint $t) {
            $t->boolean('aviso_whatsapp')->default(true);
            $t->boolean('aviso_email')->default(true);
            $t->boolean('aviso_divulgacoes')->default(true);
            $t->foreignId('avisos_alterados_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('avisos_alterados_em')->nullable();
        }));

        Schema::table('notificacoes', function (Blueprint $t) {
            $t->string('tipo', 12)->default('expediente'); // expediente | divulgacao
            $t->string('link', 500)->nullable();
            $t->timestamp('whatsapp_em')->nullable();
            $t->timestamp('email_em')->nullable();
            $t->foreignId('enviada_por')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('wpp_canais', function (Blueprint $t) {
            $t->string('tipo', 10)->default('whatsapp'); // whatsapp | site
        });

        Schema::table('wpp_conversas', function (Blueprint $t) {
            $t->string('origem', 10)->default('whatsapp'); // whatsapp | site
            $t->string('token', 64)->nullable()->unique();  // identifica o visitante no chat do site
            $t->string('email_contato')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // quem estava logado
        });

        if (!DB::table('wpp_canais')->where('tipo', 'site')->exists()) {
            $agora = now();
            $canal = DB::table('wpp_canais')->insertGetId(['nome' => 'Chat do site', 'instancia' => 'chat-do-site', 'tipo' => 'site',
                'padrao' => false, 'ativo' => true, 'hora_inicio' => '08:00', 'hora_fim' => '17:00', 'created_at' => $agora, 'updated_at' => $agora]);
            $opcao = 1;
            foreach (DB::table('wpp_filas')->where('ativa', true)->orderBy('id')->pluck('id') as $fila) {
                DB::table('wpp_canal_fila')->insert(['canal_id' => $canal, 'fila_id' => $fila, 'opcao' => $opcao++]);
            }
        }
    }

    public function down(): void
    {
        DB::table('wpp_canais')->where('tipo', 'site')->delete();
        Schema::table('wpp_conversas', function (Blueprint $t) {
            $t->dropConstrainedForeignId('user_id');
            $t->dropUnique(['token']);
            $t->dropColumn(['origem', 'token', 'email_contato']);
        });
        Schema::table('wpp_canais', fn (Blueprint $t) => $t->dropColumn('tipo'));
        Schema::table('notificacoes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('enviada_por');
            $t->dropColumn(['tipo', 'link', 'whatsapp_em', 'email_em']);
        });
        Schema::table('associados', function (Blueprint $t) {
            $t->dropConstrainedForeignId('avisos_alterados_por');
            $t->dropColumn(['aviso_whatsapp', 'aviso_email', 'aviso_divulgacoes', 'avisos_alterados_em']);
        });
    }
    /** Cadastros antigos têm datas 0000-00-00, que o modo estrito recusa ao recriar a tabela no ALTER */
    private function semModoEstrito(callable $alteracoes): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $alteracoes();

            return;
        }
        $modoAnterior = DB::selectOne('SELECT @@SESSION.sql_mode AS modo')->modo;
        DB::statement("SET SESSION sql_mode = ''");
        try {
            $alteracoes();
        } finally {
            DB::statement('SET SESSION sql_mode = ?', [$modoAnterior]);
        }
    }
};
