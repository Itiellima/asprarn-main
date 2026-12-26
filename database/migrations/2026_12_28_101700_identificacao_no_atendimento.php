<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Atendimento (WhatsApp e chat do site): o robô pede nome completo e CPF a quem não é reconhecido
 * e pergunta como a pessoa prefere ser chamada. O "como prefere ser chamado(a)" do associado fica na ficha.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wpp_conversas', function (Blueprint $t) {
            $t->string('chamar_de', 60)->nullable();
            $t->string('etapa', 10)->nullable(); // nome | cpf | chamar (identificação pelo robô); vazio = já identificado
            $t->unsignedTinyInteger('tentativas_cpf')->default(0);
        });
        $this->semModoEstrito(fn () => Schema::table('associados', fn (Blueprint $t) => $t->string('chamar_de', 60)->nullable()));
    }

    public function down(): void
    {
        Schema::table('wpp_conversas', fn (Blueprint $t) => $t->dropColumn(['chamar_de', 'etapa', 'tentativas_cpf']));
        Schema::table('associados', fn (Blueprint $t) => $t->dropColumn('chamar_de'));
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
