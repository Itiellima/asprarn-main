<?php

namespace App\Http\Controllers\Documentos;

use App\Http\Controllers\Controller;
use App\Models\DocumentoAssociadoPedido;
use App\Services\Documentos\DocumentoAssociadoService;
use DomainException;
use Illuminate\Http\Request;

/** Caixa de pedidos de documentos: Presidência e diretores responsáveis autorizam ou recusam */
class PedidosDocumentosController extends Controller
{
    public function __construct(private DocumentoAssociadoService $servico)
    {
    }

    public function index(Request $request)
    {
        $tipos = $this->servico->tiposQueAutoriza($request->user());
        abort_if($tipos->isEmpty(), 403, 'Você não autoriza nenhum documento.');
        $status = in_array($request->query('status'), ['pendente', 'autorizado', 'recusado'], true) ? $request->query('status') : 'pendente';

        return view('documentos-associado.pedidos', [
            'status' => $status,
            'pedidos' => DocumentoAssociadoPedido::with(['tipo', 'associado', 'decisor'])->whereIn('tipo_id', $tipos)
                ->where('status', $status)->latest()->paginate(30)->withQueryString(),
            'contagem' => DocumentoAssociadoPedido::whereIn('tipo_id', $tipos)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function decidir(Request $request, DocumentoAssociadoPedido $pedido)
    {
        $dados = $request->validate(['decisao' => ['required', 'in:autorizar,recusar'], 'observacao' => ['nullable', 'string', 'max:500']]);
        try {
            $this->servico->decidir($request->user(), $pedido, $dados['decisao'] === 'autorizar', $dados['observacao'] ?? null);
        } catch (DomainException $e) {
            return back()->withErrors(['documento' => $e->getMessage()]);
        }

        return back()->with('success', $dados['decisao'] === 'autorizar' ? 'Autorizado. O associado foi avisado.' : 'Recusado. O associado foi avisado com o motivo.');
    }
}
