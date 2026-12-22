<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Entradas e saídas do quadro de associados, com data e motivo.
 * É a base do relatório de filiações e desfiliações por dia, semana, mês e ano.
 *
 * Quem está fora do quadro é marcado pelo campo fixo associados.desfiliado_em (data da
 * desfiliação). Ele não depende das situações, que são cadastros livres e podem ser
 * renomeadas ou apagadas. Aqui fica o fato datado: quando entrou, quando saiu, por quê, quem registrou.
 */
return new class extends Migration
{
    public function up(): void
    {
        // As verificações deixam a migration rodar de novo se tiver parado no meio
        if (!Schema::hasTable('movimentacoes_associados')) Schema::create('movimentacoes_associados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('associado_id')->constrained('associados')->cascadeOnDelete();
            $table->string('tipo', 20); // filiacao | desfiliacao | refiliacao
            $table->date('data');
            $table->string('motivo', 80)->nullable();
            $table->text('observacao')->nullable();
            $table->string('origem', 30)->default('manual'); // manual | cadastro | historico (carga inicial)
            // Regional na data do fato: o relatório por regional não muda se o associado trocar de regional
            $table->foreignId('regional_id')->nullable()->constrained('regionais')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tipo', 'data']);
            $table->index(['associado_id', 'data']);
        });

        // Cadastros antigos têm datas '0000-00-00': o ALTER roda sem o modo estrito (nenhum dado é alterado)
        if (!Schema::hasColumn('associados', 'desfiliado_em')) {
            $this->semModoEstrito(fn () => Schema::table('associados', function (Blueprint $table) {
                $table->date('desfiliado_em')->nullable()->after('dt_inclusao')->index();
            }));
        }

        // Carga inicial já feita (migration rodando de novo): não duplica
        if (DB::table('movimentacoes_associados')->where('origem', 'historico')->exists()) {
            return;
        }

        // Tudo ou nada: se a carga falhar no meio, não fica metade registrada
        $this->semModoEstrito(fn () => DB::transaction(fn () => $this->cargaInicial()));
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

    /** Data válida (AAAA-MM-DD) ou null: cadastros antigos têm '0000-00-00', que o MySQL recusa */
    private function dataValida(...$candidatas): ?string
    {
        foreach ($candidatas as $valor) {
            $data = substr((string) $valor, 0, 10);
            if ($data !== '' && !str_starts_with($data, '0000') && strtotime($data) !== false) {
                return $data;
            }
        }

        return null;
    }

    private function cargaInicial(): void
    {
        $agora = now();

        // Carga inicial: a filiação de cada associado já cadastrado (data de inclusão ou do cadastro)
        DB::table('associados')->orderBy('id')->select(['id', 'dt_inclusao', 'created_at', 'regional_id'])
            ->chunk(500, function ($associados) use ($agora) {
                $linhas = [];
                foreach ($associados as $a) {
                    $data = $this->dataValida($a->dt_inclusao, $a->created_at);
                    if (!$data) {
                        continue;
                    }
                    $linhas[] = [
                        'associado_id' => $a->id, 'tipo' => 'filiacao', 'data' => $data,
                        'origem' => 'historico', 'regional_id' => $a->regional_id,
                        'created_at' => $agora, 'updated_at' => $agora,
                    ];
                }
                if ($linhas) {
                    DB::table('movimentacoes_associados')->insert($linhas);
                }
            });

        // Carga inicial: a ASPRA marca com a situação INATIVO quem saiu da associação (confirmado
        // pela diretoria em 22/12/2026). Esta é a única vez que o sistema procura a situação pelo nome:
        // daqui em diante vale o campo desfiliado_em.
        $inativos = DB::table('situacoes')->whereRaw('LOWER(TRIM(nome)) IN (?, ?)', ['inativo', 'desfiliado'])->pluck('id');

        if ($inativos->isNotEmpty()) {
            $marcados = DB::table('associado_situacao')
                ->join('associados', 'associados.id', '=', 'associado_situacao.associado_id')
                ->whereIn('situacao_id', $inativos)
                ->get(['associado_situacao.associado_id', 'associado_situacao.created_at', 'associado_situacao.data_inicio',
                    'associados.updated_at', 'associados.regional_id']);

            // Um associado marcado com as duas situações conta uma vez só
            foreach ($marcados->unique('associado_id') as $m) {
                $data = $this->dataValida($m->data_inicio, $m->created_at, $m->updated_at, $agora);
                DB::table('movimentacoes_associados')->insert([
                    'associado_id' => $m->associado_id, 'tipo' => 'desfiliacao', 'data' => $data,
                    'motivo' => 'Não informado', 'origem' => 'historico', 'regional_id' => $m->regional_id,
                    'observacao' => 'Carga inicial: data em que a situação INATIVO foi marcada no sistema.',
                    'created_at' => $agora, 'updated_at' => $agora,
                ]);
                DB::table('associados')->where('id', $m->associado_id)->update(['desfiliado_em' => $data]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('movimentacoes_associados');

        if (Schema::hasColumn('associados', 'desfiliado_em')) {
            $this->semModoEstrito(fn () => Schema::table('associados', function (Blueprint $table) {
                $table->dropIndex(['desfiliado_em']);
                $table->dropColumn('desfiliado_em');
            }));
        }
    }
};
