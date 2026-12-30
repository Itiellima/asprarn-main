<?php

namespace App\Http\Controllers\Admin\Associados;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\Plano;
use App\Services\AuditoriaService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Plano do associado (Financeiro → Planos): usado nos convênios (serviços por plano) e na folha de consignações */
class AssociadoPlanoController extends Controller
{
    public function __construct(private AuditoriaService $auditoria)
    {
    }

    public function store(Request $r, int $id)
    {
        $a = Associado::findOrFail($id); // quem é de uma regional só mexe nos associados dela
        $d = $r->validate(['plano_id' => 'required|exists:planos,id', 'data_inicio' => 'required|date', 'data_fim' => 'nullable|date|after_or_equal:data_inicio'],
            ['plano_id.required' => 'Escolha o plano.', 'data_fim.after_or_equal' => 'O fim tem que ser depois do início.']);
        $plano = Plano::findOrFail($d['plano_id']);
        $inicio = Carbon::parse($d['data_inicio']);

        DB::transaction(function () use ($a, $plano, $inicio, $d) {
            // Um plano por vez: o anterior vale até a véspera do novo (só mexe nos que se sobrepõem ao novo período)
            $vespera = $inicio->copy()->subDay()->toDateString();
            $sobrepostos = DB::table('associado_plano')->where('associado_id', $a->id)->where('ativo', true)
                ->where(fn ($q) => $q->whereNull('data_fim')->orWhere('data_fim', '>=', $inicio->toDateString()))
                ->when($d['data_fim'] ?? null, fn ($q, $fim) => $q->where('data_inicio', '<=', $fim))
                ->lockForUpdate()->get();
            foreach ($sobrepostos as $v) {
                $comeco = Carbon::parse($v->data_inicio)->toDateString();
                // Começa no mesmo dia ou depois do novo: foi substituído, e o fim nunca fica antes do início
                $fim = max($comeco, $vespera);
                DB::table('associado_plano')->where('id', $v->id)->update(['data_fim' => $fim,
                    'ativo' => $comeco <= $vespera && $fim >= now()->toDateString(), 'updated_at' => now()]);
            }
            DB::table('associado_plano')->insert(['associado_id' => $a->id, 'plano_id' => $plano->id, 'data_inicio' => $inicio->toDateString(),
                'data_fim' => $d['data_fim'] ?? null, 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
        });
        $this->auditoria->registrar('associado_plano', ['recurso_tipo' => 'Associado', 'recurso_id' => $a->id,
            'recurso_descricao' => "Plano {$plano->nome} para {$a->nome}, a partir de {$inicio->format('d/m/Y')}" . (!empty($d['data_fim']) ? ' até ' . Carbon::parse($d['data_fim'])->format('d/m/Y') : '')]);

        return back()->with('success', "Plano {$plano->nome} registrado para {$a->nome}.");
    }

    public function encerrar(Request $r, int $id, int $vinculo)
    {
        $a = Associado::findOrFail($id); // quem é de uma regional só mexe nos associados dela
        $v = DB::table('associado_plano')->where('associado_id', $a->id)->where('id', $vinculo)->first();
        abort_unless($v, 404);
        // Plano que ainda não começou: é cancelado, sem ficar com o fim antes do início
        $fim = max(Carbon::parse($v->data_inicio)->toDateString(), now()->toDateString());
        DB::table('associado_plano')->where('id', $v->id)->update(['ativo' => false, 'data_fim' => $fim, 'updated_at' => now()]);
        $nome = Plano::whereKey($v->plano_id)->value('nome');
        $this->auditoria->registrar('associado_plano', ['recurso_tipo' => 'Associado', 'recurso_id' => $a->id,
            'recurso_descricao' => "Plano {$nome} de {$a->nome} encerrado em " . now()->format('d/m/Y')]);

        return back()->with('success', "Plano {$nome} encerrado.");
    }
}
