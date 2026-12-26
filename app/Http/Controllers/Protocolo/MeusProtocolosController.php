<?php

namespace App\Http\Controllers\Protocolo;

use App\Http\Controllers\Controller;
use App\Models\ProtocoloDocumento;
use App\Models\ProtocoloProcesso;
use App\Models\ProtocoloTipo;
use App\Services\Protocolo\ProtocoloService;
use DomainException;
use Illuminate\Http\Request;

/** Área do associado: protocolar requerimento e acompanhar os próprios processos */
class MeusProtocolosController extends Controller
{
    public function __construct(private ProtocoloService $servico)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->associado_id, 403, 'Seu usuário não está ligado a um cadastro de associado.');

        return view('protocolo.associado.index', [
            'processos' => ProtocoloProcesso::with('tipo')->where('interessado_associado_id', $user->associado_id)->latest()->get(),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->associado_id, 403);

        return view('protocolo.associado.create', [
            'tipos' => ProtocoloTipo::where('ativo', true)->where('associado_pode_abrir', true)->with(['campos' => fn ($q) => $q->where('ativo', true)->where('associado_preenche', true)])->orderBy('nome')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $dados = $request->validate([
            'tipo_id' => ['required', 'integer', 'exists:protocolo_tipos,id'],
            'assunto' => ['required', 'string', 'max:250'],
            'texto' => ['required', 'string', 'min:10', 'max:10000'],
            'anexos' => ['nullable', 'array', 'max:10'],
            'anexos.*' => ['file', 'max:10240'],
            'senha' => ['required', 'string'],
        ], [
            'texto.required' => 'Escreva o seu pedido.',
            'senha.required' => 'Digite sua senha para assinar o requerimento.',
            'anexos.*.max' => 'Cada anexo pode ter no máximo 10 MB.',
            'anexos.*.uploaded' => 'Um anexo não chegou ao servidor. Cada arquivo pode ter até 10 MB, e o envio inteiro até 20 MB.',
        ]);

        $ferramentas = app(\App\Services\Protocolo\FerramentasService::class);
        $campos = (array) $request->input('campos', []);
        $ferramentas->validarCampos((int) $dados['tipo_id'], $campos, true);

        try {
            $p = $this->servico->abrirPeloAssociado($request->user(), $dados, $request->file('anexos', []), $dados['senha']);
        } catch (DomainException $e) {
            return back()->withInput($request->except('senha'))->with('error', $e->getMessage());
        }
        $ferramentas->gravarCampos($p, $campos, true);

        return redirect()->route('meus-protocolos.show', $p)
            ->with('success', "Requerimento protocolado sob o nº {$p->numero}. Acompanhe o andamento por aqui.");
    }

    public function show(Request $request, ProtocoloProcesso $processo)
    {
        abort_unless($this->servico->ehInteressado($request->user(), $processo), 403);

        $processo->load('tipo', 'abertoEm');

        return view('protocolo.associado.show', [
            'p' => $processo,
            'documentos' => $processo->documentos()->with('assinaturas')->where('visivel_interessado', true)->where('status', '!=', 'rascunho')->get(),
            'andamentos' => $processo->andamentos()->where('visivel_interessado', true)->get(),
        ]);
    }

    public function responder(Request $request, ProtocoloProcesso $processo)
    {
        $dados = $request->validate([
            'texto' => ['required', 'string', 'min:3', 'max:10000'],
            'anexos' => ['nullable', 'array', 'max:10'],
            'anexos.*' => ['file', 'max:10240'],
            'senha' => ['required', 'string'],
        ], [
            'senha.required' => 'Digite sua senha para assinar a resposta.',
            'anexos.*.max' => 'Cada anexo pode ter no máximo 10 MB.',
            'anexos.*.uploaded' => 'Um anexo não chegou ao servidor. Cada arquivo pode ter até 10 MB, e o envio inteiro até 20 MB.',
        ]);

        try {
            $this->servico->responderDiligencia($request->user(), $processo, $dados['texto'], $request->file('anexos', []), $dados['senha']);
        } catch (DomainException $e) {
            return back()->withInput($request->except('senha'))->with('error', $e->getMessage());
        }

        return back()->with('success', 'Resposta enviada à ASPRA.');
    }

    public function documento(Request $request, ProtocoloDocumento $documento)
    {
        $documento->load('processo', 'assinaturas');
        abort_unless($this->servico->ehInteressado($request->user(), $documento->processo)
            && $documento->visivel_interessado && $documento->status !== 'rascunho', 403);

        if ($documento->externo()) {
            return ProtocoloDocumentoController::entregarArquivo($documento);
        }

        return view('protocolo.imprimir', ['doc' => $documento]);
    }
}
