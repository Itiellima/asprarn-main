<?php

use App\Services\Juridico\ImportarAcoesAntigas;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Unificação do sistema administrativo com o Jurídico e a Votação (decisão do presidente em 24/12/2026).
 * - Agenda de atendimentos com advogado passa a ser parte do Jurídico e cada atendimento pode virar um caso.
 * - O cadastro de advogados da agenda fica ligado ao usuário do advogado (para ele ser responsável pelo caso).
 * - A antiga lista "Ações judiciais" vira casos coletivos do Jurídico (ImportarAcoesAntigas).
 * - A conversa de WhatsApp do jurídico pode abrir um caso.
 * Idempotente, como as demais.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['atendimentos', 'acao_judicial', 'wpp_conversas'] as $tabela) {
            if (Schema::hasTable($tabela) && !Schema::hasColumn($tabela, 'caso_id')) {
                $this->semModoEstrito(fn () => Schema::table($tabela, fn (Blueprint $t) => $t->foreignId('caso_id')->nullable()->constrained('jur_casos')->nullOnDelete()));
            }
        }

        if (Schema::hasTable('advogados') && !Schema::hasColumn('advogados', 'user_id')) {
            Schema::table('advogados', fn (Blueprint $t) => $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete());
        }

        // Liga o advogado da agenda ao usuário com o mesmo e-mail (o resto a equipe liga na tela de advogados)
        if (Schema::hasTable('advogados')) {
            foreach (DB::table('advogados')->whereNull('user_id')->whereNotNull('email')->get(['id', 'email']) as $adv) {
                $userId = DB::table('users')->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($adv->email))])->value('id');
                if ($userId) {
                    DB::table('advogados')->where('id', $adv->id)->update(['user_id' => $userId]);
                }
            }
        }

        app(ImportarAcoesAntigas::class)->executar();
    }

    public function down(): void
    {
        // Mantém os casos criados (são dados do Jurídico); só desfaz as ligações
        foreach (['atendimentos', 'acao_judicial', 'wpp_conversas'] as $tabela) {
            if (Schema::hasColumn($tabela, 'caso_id')) {
                Schema::table($tabela, function (Blueprint $t) {
                    $t->dropConstrainedForeignId('caso_id');
                });
            }
        }
        if (Schema::hasColumn('advogados', 'user_id')) {
            Schema::table('advogados', fn (Blueprint $t) => $t->dropConstrainedForeignId('user_id'));
        }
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
