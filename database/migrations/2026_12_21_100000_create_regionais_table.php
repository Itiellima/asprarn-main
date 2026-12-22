<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Regionais da ASPRA (Sede e núcleos do interior).
 *
 * Usuário com regional_id só enxerga os associados da própria regional.
 * Usuário sem regional (equipe da Sede, admin, presidente) enxerga tudo.
 */
return new class extends Migration
{
    public function up(): void
    {
        // As verificações abaixo deixam a migration rodar de novo se tiver parado no meio
        if (!Schema::hasTable('regionais')) {
            Schema::create('regionais', function (Blueprint $table) {
                $table->id();
                $table->string('nome');
                $table->string('sigla', 20)->nullable();
                $table->string('cidade')->nullable();
                $table->boolean('matriz')->default(false);
                $table->date('data_abertura')->nullable();
                $table->string('telefone', 20)->nullable();
                $table->string('email')->nullable();
                $table->boolean('ativo')->default(true);
                $table->timestamps();
            });
        }

        // Cadastros antigos têm datas '0000-00-00' (ex.: dt_nasc). Ao criar a chave estrangeira,
        // o MySQL refaz a tabela e o modo estrito recusa essas datas. O modo estrito é desligado
        // só nesta conexão e só durante o ALTER; nenhum dado é alterado.
        $this->semModoEstrito(function () {
            $this->adicionarRegional('associados', 'id');
            $this->adicionarRegional('users', 'associado_id');
        });

        if (DB::table('regionais')->exists()) {
            return;
        }

        // Regionais que a ASPRA já tem
        $agora = now();
        DB::table('regionais')->insert([
            ['nome' => 'Sede', 'sigla' => 'SEDE', 'cidade' => 'Natal', 'matriz' => true, 'data_abertura' => '2003-04-21', 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora],
            ['nome' => 'Regional Caicó', 'sigla' => 'RC', 'cidade' => 'Caicó', 'matriz' => false, 'data_abertura' => '2025-07-20', 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora],
            ['nome' => 'Regional Mossoró', 'sigla' => 'RM', 'cidade' => 'Mossoró', 'matriz' => false, 'data_abertura' => '2025-07-20', 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora],
            ['nome' => 'Regional Nova Cruz', 'sigla' => 'RNC', 'cidade' => 'Nova Cruz', 'matriz' => false, 'data_abertura' => '2026-06-01', 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora],
        ]);
    }

    /** Cria a coluna regional_id (se faltar) e a chave estrangeira (se faltar) */
    private function adicionarRegional(string $tabela, string $depoisDe): void
    {
        if (!Schema::hasColumn($tabela, 'regional_id')) {
            Schema::table($tabela, function (Blueprint $table) use ($depoisDe) {
                $table->foreignId('regional_id')->nullable()->after($depoisDe);
            });
        }

        $temChave = collect(Schema::getForeignKeys($tabela))
            ->contains(fn ($chave) => $chave['columns'] === ['regional_id']);

        if (!$temChave) {
            Schema::table($tabela, function (Blueprint $table) {
                $table->foreign('regional_id')->references('id')->on('regionais')->nullOnDelete();
            });
        }
    }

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

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('regional_id');
        });

        Schema::table('associados', function (Blueprint $table) {
            $table->dropConstrainedForeignId('regional_id');
        });

        Schema::dropIfExists('regionais');
    }
};
