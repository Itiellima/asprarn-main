<?php

namespace App\Http\Controllers\Protocolo;

use App\Http\Controllers\Controller;
use App\Models\ProtocoloDocumento;
use App\Models\ProtocoloDocumentoAssinatura;
use App\Models\ProtocoloProcesso;
use App\Services\Protocolo\ProtocoloService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Documentos dos processos (equipe) e conferência pública da assinatura */
class ProtocoloDocumentoController extends Controller
{
    public function __construct(private ProtocoloService $servico)
    {
    }

    public function create(Request $request, ProtocoloProcesso $processo)
    {
        abort_unless($this->servico->podeVer($request->user(), $processo), 403);

        return view('protocolo.documento-form', ['p' => $processo, 'doc' => null, 'especie' => $request->input('especie', 'despacho')]);
    }

    public function store(Request $request, ProtocoloProcesso $processo)
    {
        $dados = $this->validar($request, true);

        try {
            $doc = $this->servico->criarDocumento($request->user(), $processo, $this->unidade($request, $processo), $dados);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('protocolo.documentos.show', $doc)->with('success', 'Rascunho salvo. Confira e assine.');
    }

    public function edit(Request $request, ProtocoloDocumento $documento)
    {
        abort_unless($this->servico->podeVer($request->user(), $documento->processo), 403);

        return view('protocolo.documento-form', ['p' => $documento->processo, 'doc' => $documento, 'especie' => $documento->especie]);
    }

    public function update(Request $request, ProtocoloDocumento $documento)
    {
        $dados = $this->validar($request, false);

        return $this->executar(fn () => $this->servico->editarRascunho($request->user(), $documento, $dados), 'Rascunho atualizado.',
            route('protocolo.documentos.show', $documento));
    }

    public function destroy(Request $request, ProtocoloDocumento $documento)
    {
        $processo = $documento->processo;

        return $this->executar(fn () => $this->servico->excluirRascunho($request->user(), $documento), 'Rascunho excluído.', route('protocolo.show', $processo));
    }

    public function show(Request $request, ProtocoloDocumento $documento)
    {
        $documento->load('processo', 'assinaturas', 'unidade', 'autor:id,name');
        abort_unless($this->servico->podeVer($request->user(), $documento->processo), 403);

        $unidade = ProtocoloController::unidadeAtual($request, $this->servico, $documento->processo);

        return view('protocolo.documento', [
            'doc' => $documento,
            'p' => $documento->processo,
            'podeEditar' => $documento->rascunho() && $documento->assinaturas->isEmpty() && $unidade && $unidade->id === $documento->unidade_id
                && $documento->processo->abertoEm()->whereKey($unidade->id)->exists(),
            'jaAssinou' => $documento->assinaturas->contains('user_id', $request->user()->id),
        ]);
    }

    public function assinar(Request $request, ProtocoloDocumento $documento)
    {
        $dados = $request->validate(['senha' => ['required', 'string'], 'cargo' => ['nullable', 'string', 'max:120']],
            ['senha.required' => 'Digite sua senha para assinar.']);

        return $this->executar(fn () => $this->servico->assinar($request->user(), $documento, $dados['senha'], $dados['cargo'] ?? null), 'Documento assinado.');
    }

    public function cancelar(Request $request, ProtocoloDocumento $documento)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:2000']], ['motivo.required' => 'Informe o motivo do cancelamento.']);

        return $this->executar(fn () => $this->servico->cancelarDocumento($request->user(), $documento, $dados['motivo']), 'Documento cancelado. Ele continua no processo, marcado como cancelado.');
    }

    public function juntar(Request $request, ProtocoloProcesso $processo)
    {
        $dados = $request->validate([
            'arquivo' => ['required', 'file', 'max:10240'],
            'titulo' => ['required', 'string', 'max:200'],
            'visivel_interessado' => ['nullable', 'boolean'],
        ], [
            'arquivo.required' => 'Escolha o arquivo.',
            'arquivo.max' => 'O arquivo pode ter no máximo 10 MB.',
            'arquivo.uploaded' => 'O arquivo não chegou ao servidor. Ele pode ter mais de 10 MB.',
            'titulo.required' => 'Dê um nome ao documento.',
        ]);

        return $this->executar(fn () => $this->servico->juntarExterno($request->user(), $processo, $this->unidade($request, $processo), $request->file('arquivo'),
            $dados['titulo'], (bool) ($dados['visivel_interessado'] ?? false)), 'Documento juntado ao processo.');
    }

    public function arquivo(Request $request, ProtocoloDocumento $documento)
    {
        abort_unless($this->servico->podeVer($request->user(), $documento->processo), 403);

        return $this->entregarArquivo($documento);
    }

    public function imprimir(Request $request, ProtocoloDocumento $documento)
    {
        $documento->load('processo.tipo', 'assinaturas');
        abort_unless($this->servico->podeVer($request->user(), $documento->processo), 403);

        return view('protocolo.imprimir', ['doc' => $documento]);
    }

    /** Página pública: confere a assinatura pelo código, sem mostrar o conteúdo */
    public function verificar(string $codigo)
    {
        $assinatura = ProtocoloDocumentoAssinatura::with('documento.processo', 'documento.assinaturas')
            ->where('codigo', strtoupper(trim($codigo)))->first();

        return view('protocolo.verificar', ['a' => $assinatura, 'codigo' => $codigo]);
    }

    // ------------------------------------------------------------------

    public static function entregarArquivo(ProtocoloDocumento $doc)
    {
        abort_unless($doc->arquivo && Storage::disk(ProtocoloService::DISCO)->exists($doc->arquivo), 404);

        return Storage::disk(ProtocoloService::DISCO)->response($doc->arquivo, $doc->arquivo_nome ?: 'documento-' . $doc->numeroDocumento());
    }

    private function unidade(Request $request, ProtocoloProcesso $processo)
    {
        $u = ProtocoloController::unidadeAtual($request, $this->servico, $processo);
        abort_unless($u, 403, 'Você não faz parte de nenhum setor do protocolo.');

        return $u;
    }

    private function validar(Request $request, bool $novo): array
    {
        return $request->validate([
            'especie' => [$novo ? 'required' : 'nullable', Rule::in(array_keys(ProtocoloDocumento::ESPECIES_INTERNAS))],
            'titulo' => ['required', 'string', 'max:200'],
            'conteudo' => ['required', 'string', 'max:60000'],
            'visivel_interessado' => ['nullable', 'boolean'],
        ], ['conteudo.required' => 'Escreva o texto do documento.']);
    }

    private function executar(callable $acao, string $sucesso, ?string $destino = null)
    {
        try {
            $acao();
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $destino ? redirect($destino)->with('success', $sucesso) : back()->with('success', $sucesso);
    }
}
