<?php

namespace App\Http\Controllers\Associado;

use App\Http\Controllers\Controller;
use App\Models\PrestacaoContas;
use Illuminate\Http\Request;

/**
 * Transparência para o associado: só meses com a prestação aprovada pelo Conselho Fiscal,
 * em percentuais e gráficos simples. Nada de lançamento individual nem nome de fornecedor.
 */
class TransparenciaController extends Controller
{
    public function index(Request $request)
    {
        $aprovadas = PrestacaoContas::whereIn('status', [PrestacaoContas::APROVADA, PrestacaoContas::APROVADA_RESSALVAS])
            ->orderBy('competencia')
            ->get();

        $anos = $aprovadas->map(fn ($p) => (int) $p->competencia->format('Y'))->unique()->sortDesc()->values();
        $ano = (int) $request->input('ano', $anos->first() ?? now()->year);

        $doAno = $aprovadas->filter(fn ($p) => (int) $p->competencia->format('Y') === $ano)->values();

        // Despesas do ano por categoria (soma dos meses aprovados)
        $despesas = [];
        $receitas = [];
        foreach ($doAno as $p) {
            foreach ($p->resumo['despesas_por_categoria'] ?? [] as $categoria => $d) {
                $despesas[$categoria] = ($despesas[$categoria] ?? 0) + (float) $d['valor'];
            }
            foreach ($p->resumo['receitas_por_categoria'] ?? [] as $categoria => $d) {
                $receitas[$categoria] = ($receitas[$categoria] ?? 0) + (float) $d['valor'];
            }
        }
        arsort($despesas);
        arsort($receitas);

        $totalDespesas = array_sum($despesas);
        $totalReceitas = array_sum($receitas);

        return view('transparencia.index', [
            'ano' => $ano,
            'anos' => $anos,
            'meses' => $doAno,
            'despesas' => collect($despesas)->map(fn ($v) => ['valor' => $v, 'pct' => $totalDespesas > 0 ? round($v / $totalDespesas * 100, 1) : 0]),
            'receitas' => collect($receitas)->map(fn ($v) => ['valor' => $v, 'pct' => $totalReceitas > 0 ? round($v / $totalReceitas * 100, 1) : 0]),
            'totalDespesas' => $totalDespesas,
            'totalReceitas' => $totalReceitas,
            'saldoFinal' => $doAno->last()?->saldo_final,
        ]);
    }
}
