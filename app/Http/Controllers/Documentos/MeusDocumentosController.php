<?php

namespace App\Http\Controllers\Documentos;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\DocumentoAssociadoPedido;
use App\Models\DocumentoAssociadoTipo;
use App\Services\Documentos\DocumentoAssociadoService;
use DomainException;
use Illuminate\Http\Request;

/** Minha Página → Meus documentos: o associado pede e, autorizado, baixa */
class MeusDocumentosController extends Controller
{
    public function __construct(private DocumentoAssociadoService $servico)
    {
    }

    private function associado(Request $request): Associado
    {
        abort_unless($request->user()->associado_id, 403, 'Seu usuário não está ligado a um cadastro de associado.');

        return Associado::withoutGlobalScopes()->findOrFail($request->user()->associado_id);
    }

    public function index(Request $request)
    {
        $associado = $this->associado($request);

        return view('documentos-associado.meus', [
            'tipos' => DocumentoAssociadoTipo::where('disponivel', true)->orderBy('ordem')->get(),
            'pedidos' => DocumentoAssociadoPedido::with('tipo')->where('associado_id', $associado->id)->latest()->limit(50)->get(),
        ]);
    }

    public function pedir(Request $request, DocumentoAssociadoTipo $tipo)
    {
        $dados = $request->validate(['finalidade' => ['nullable', 'string', 'max:300']]);
        try {
            $pedido = $this->servico->pedir($request->user(), $this->associado($request), $tipo, $dados['finalidade'] ?? null);
        } catch (DomainException $e) {
            return back()->withErrors(['documento' => $e->getMessage()]);
        }

        return back()->with('success', $pedido->status === 'autorizado'
            ? 'Documento liberado: clique em "Baixar".'
            : 'Pedido enviado. Você será avisado aqui quando for autorizado.');
    }

    public function baixar(Request $request, DocumentoAssociadoPedido $pedido)
    {
        abort_unless((int) $pedido->associado_id === (int) $this->associado($request)->id, 403);
        if (!$pedido->podeBaixar()) {
            return redirect()->route('meus-documentos.index')->withErrors(['documento' => $pedido->status === 'autorizado'
                ? 'O prazo para baixar este documento acabou. Faça um novo pedido.'
                : 'Este documento ainda não foi autorizado.']);
        }

        return $this->servico->render($pedido);
    }
}
