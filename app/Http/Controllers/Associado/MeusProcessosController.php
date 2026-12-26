<?php

namespace App\Http\Controllers\Associado;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\Juridico\Documento;
use App\Services\AuditoriaService;
use App\Services\Juridico\CasoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Minha Página → Meus processos: os processos que os advogados da ASPRA acompanham para o associado, ativos e
 * arquivados (ele pode esconder os arquivados), com as informações públicas: classe, vara/órgão, instância,
 * magistrado, última movimentação e decisões. Notas internas, peças e responsáveis não aparecem.
 */
class MeusProcessosController extends Controller
{
    private function associado(Request $request): Associado
    {
        abort_unless($request->user()->associado_id, 403);

        return Associado::withoutGlobalScopes()->findOrFail($request->user()->associado_id);
    }

    public function index(Request $request)
    {
        $a = $this->associado($request);
        $ocultar = (bool) $request->user()->ocultar_processos_arquivados;
        $casos = $a->casosJuridicos()
            ->with(['tipo:id,nome', 'movimentos', 'andamentos' => fn ($q) => $q->where('visivel_associado', true)->latest('created_at'),
                'documentos' => fn ($q) => $q->where('categoria', 'decisao')->where('visivel_associado', true)->where('status', '!=', 'cancelado')->latest()])
            ->when($ocultar, fn ($q) => $q->where('etapa', '!=', 'encerrado'))
            ->orderByRaw("CASE WHEN etapa = 'encerrado' THEN 1 ELSE 0 END")->orderByDesc('jur_casos.created_at')->get();

        return view('meus-processos.index', ['casos' => $casos, 'ocultar' => $ocultar,
            'arquivados' => $a->casosJuridicos()->where('etapa', 'encerrado')->count()]);
    }

    public function arquivados(Request $request)
    {
        $request->user()->forceFill(['ocultar_processos_arquivados' => !$request->user()->ocultar_processos_arquivados])->save();

        return back();
    }

    /** Decisão juntada pela equipe e marcada como visível para o associado */
    public function documento(Request $request, Documento $documento, AuditoriaService $auditoria)
    {
        $a = $this->associado($request);
        abort_unless($documento->visivel_associado && $documento->status !== 'cancelado'
            && $documento->caso?->associados()->whereKey($a->id)->exists(), 403);
        abort_unless(Storage::disk(CasoService::DISCO)->exists($documento->arquivo), 404);
        $auditoria->registrar('baixou', ['recurso_tipo' => 'Documento', 'recurso_id' => $documento->id, 'recurso_descricao' => $documento->descricaoAuditoria() . ' (pelo associado)'], $request->user());

        return Storage::disk(CasoService::DISCO)->response($documento->arquivo, Str::slug($documento->titulo) . '.' . pathinfo($documento->arquivo, PATHINFO_EXTENSION));
    }
}
