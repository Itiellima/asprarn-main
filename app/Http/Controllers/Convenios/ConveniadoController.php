<?php

namespace App\Http\Controllers\Convenios;

use App\Http\Controllers\Controller;
use App\Models\ConvenioGuia;
use App\Services\Convenios\ConvenioService;
use DomainException;
use Illuminate\Http\Request;

/** Área da empresa conveniada: confere a guia (código ou CPF) e confirma o atendimento. Só as guias dela. */
class ConveniadoController extends Controller
{
    public function __construct(private ConvenioService $servico)
    {
    }

    private function empresa(Request $request)
    {
        $e = $request->user()->empresa_id ? \App\Models\Empresa::find($request->user()->empresa_id) : null;
        abort_unless($e && $e->convenio_ativo, 403, 'O convênio desta empresa não está ativo. Fale com a ASPRA.');

        return $e;
    }

    public function index(Request $request)
    {
        $empresa = $this->empresa($request);
        $termo = trim((string) $request->query('busca'));

        return view('conveniado.index', [
            'empresa' => $empresa, 'termo' => $termo,
            'resultado' => $termo !== '' ? $this->servico->buscarParaEmpresa($request->user(), $termo) : null,
            'realizadas' => ConvenioGuia::with('servico')->where('empresa_id', $empresa->id)->where('status', 'realizada')
                ->where('realizada_em', '>=', now()->startOfMonth())->latest('realizada_em')->get(),
        ]);
    }

    public function confirmar(Request $request, ConvenioGuia $guia)
    {
        $this->empresa($request);
        $d = $request->validate(['profissional' => ['nullable', 'string', 'max:150'], 'observacao' => ['nullable', 'string', 'max:500']]);
        try {
            $this->servico->confirmar($request->user(), $guia, $d['profissional'] ?? null, $d['observacao'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Atendimento da guia {$guia->codigo} confirmado. Obrigado!");
    }

    public function relatorio(Request $request)
    {
        $empresa = $this->empresa($request);
        $mes = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('mes')) ? $request->query('mes') : now()->format('Y-m');
        $linhas = ["\xEF\xBB\xBFCódigo;Data;Beneficiário;Serviço;Profissional;Valor"];
        foreach (ConvenioGuia::with('servico')->where('empresa_id', $empresa->id)->where('status', 'realizada')
            ->whereBetween('realizada_em', [$mes . '-01 00:00:00', date('Y-m-t 23:59:59', strtotime($mes . '-01'))])->orderBy('realizada_em')->get() as $g) {
            $linhas[] = implode(';', array_map(fn ($v) => '"' . str_replace('"', '""', (string) $v) . '"', [$g->codigo, $g->realizada_em->format('d/m/Y'), $g->beneficiario,
                $g->servico?->nome, $g->profissional, $g->valor !== null ? number_format((float) $g->valor, 2, ',', '') : '']));
        }

        return response(implode("\r\n", $linhas), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"atendimentos_ASPRA_{$mes}.csv\""]);
    }
}
