<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ajustes pedidos pelo presidente em 24/12/2026:
 * - delegação das autorizações, por tipo (quem o presidente escolher);
 * - situação militar (ativo, reserva remunerada, reformado) separada da situação na associação,
 *   porque "INATIVO" era usado para as duas coisas;
 * - conferência, um por um, de quem a carga inicial marcou como desfiliado por estar como INATIVO;
 * - cargo do usuário na regional (presidente, vice, tesoureiro, secretário ou outro).
 * Reexecutável (MariaDB não desfaz DDL se parar no meio).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('aprovacao_delegacoes')) {
            Schema::create('aprovacao_delegacoes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('tipo', 40); // mesmo código de Aprovacao::TIPOS
                $table->foreignId('concedida_por')->nullable()->constrained('users')->nullOnDelete();
                $table->string('observacao', 255)->nullable();
                $table->timestamp('revogada_em')->nullable();
                $table->foreignId('revogada_por')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['user_id', 'tipo', 'revogada_em']);
            });
        }

        $this->semModoEstrito(function () {
            if (!Schema::hasColumn('associados', 'situacao_militar')) {
                Schema::table('associados', function (Blueprint $table) {
                    $table->string('situacao_militar', 20)->nullable()->after('desfiliado_em'); // ativo | reserva | reformado
                });
            }
        });

        if (!Schema::hasColumn('movimentacoes_associados', 'conferir')) {
            Schema::table('movimentacoes_associados', function (Blueprint $table) {
                $table->boolean('conferir')->default(false)->after('origem');
                $table->timestamp('conferido_em')->nullable()->after('conferir');
                $table->foreignId('conferido_por')->nullable()->after('conferido_em')->constrained('users')->nullOnDelete();
            });

            // A carga inicial tratou como desfiliado todo associado com a situação INATIVO.
            // Como INATIVO também marca o militar da reserva ou reformado, cada um precisa ser conferido.
            DB::table('movimentacoes_associados')
                ->where('origem', 'historico')
                ->where('tipo', 'desfiliacao')
                ->where('observacao', 'like', '%INATIVO%')
                ->update(['conferir' => true]);
        }

        if (!Schema::hasColumn('users', 'regional_cargo')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('regional_cargo', 60)->nullable()->after('regional_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('aprovacao_delegacoes');
        if (Schema::hasColumn('users', 'regional_cargo')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('regional_cargo'));
        }
        if (Schema::hasColumn('movimentacoes_associados', 'conferir')) {
            Schema::table('movimentacoes_associados', function (Blueprint $t) {
                $t->dropConstrainedForeignId('conferido_por');
                $t->dropColumn(['conferir', 'conferido_em']);
            });
        }
        if (Schema::hasColumn('associados', 'situacao_militar')) {
            $this->semModoEstrito(fn () => Schema::table('associados', fn (Blueprint $t) => $t->dropColumn('situacao_militar')));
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
};
