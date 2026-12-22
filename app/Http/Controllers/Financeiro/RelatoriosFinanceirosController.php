<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Services\Financeiro\RelatorioFinanceiroService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Relatórios do financeiro: resultado do período por categoria e fluxo de caixa do ano.
 * Presidente, admin e financeiro.
 */
class RelatoriosFinanceirosController extends Controller
{
    public function resultado(Request $request, RelatorioFinanceiroService $relatorios)
    {
        $dados = $request->validate([
            'de' => ['nullable', 'date'],
            'ate' => ['nullable', 'date', 'after_or_equal:de'],
        ]);

        $de = isset($dados['de']) ? Carbon::parse($dados['de'])->startOfDay() : now()->startOfYear();
        $ate = isset($dados['ate']) ? Carbon::parse($dados['ate'])->endOfDay() : now()->endOfMonth();

        return view('financeiro.relatorios.resultado', [
            'r' => $relatorios->resumo($de, $ate),
            'de' => $de,
            'ate' => $ate,
        ]);
    }

    public function fluxo(Request $request, RelatorioFinanceiroService $relatorios)
    {
        $ano = (int) $request->input('ano', now()->year);
        if ($ano < 2000 || $ano > now()->year + 1) {
            $ano = now()->year;
        }

        return view('financeiro.relatorios.fluxo', [
            'ano' => $ano,
            'meses' => $relatorios->fluxoDeCaixa($ano),
        ]);
    }
}
