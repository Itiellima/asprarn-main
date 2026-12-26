<?php

namespace App\Http\Controllers\Associado;

use App\Http\Controllers\Controller;
use App\Models\Financeiro\DecisaoInstancia;
use App\Models\Financeiro\TransparenciaConfig;
use App\Services\Financeiro\TransparenciaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Transparência para o associado: só meses com a decisão final de aprovação
 * (Conselho Fiscal, Conselho Deliberativo ou Assembleia Geral – vale a instância mais alta),
 * em percentuais e gráficos simples. Nada de lançamento individual nem nome de fornecedor.
 * O associado escolhe o período entre os que a Presidência ligou (o anual, do Estatuto, está sempre ligado).
 */
class TransparenciaController extends Controller
{
    public function index(Request $request, TransparenciaService $servico)
    {
        $ligadas = TransparenciaConfig::atual()->ligadas();
        $periodicidade = array_key_exists($request->input('periodicidade'), $ligadas) ? $request->input('periodicidade') : 'anual';

        $aprovadas = $servico->aprovadas();
        $periodos = $servico->periodos($periodicidade, $aprovadas);
        $periodo = $periodos->firstWhere('chave', (string) $request->input('periodo')) ?? $periodos->first();

        return view('transparencia.index', [
            'ligadas' => $ligadas,
            'periodicidade' => $periodicidade,
            'periodos' => $periodos,
            'periodo' => $periodo,
            'meses' => $periodo['meses'] ?? collect(),
        ] + $servico->resumo($periodo['meses'] ?? collect()));
    }

    /** Ata da reunião ou da assembleia que decidiu sobre as contas */
    public function ata(DecisaoInstancia $decisao)
    {
        abort_unless($decisao->ata_caminho && Storage::disk('documentos')->exists($decisao->ata_caminho), 404);

        return Storage::disk('documentos')->download($decisao->ata_caminho, 'Ata - ' . \Illuminate\Support\Str::slug($decisao->descricao) . '.pdf');
    }
}
