<?php

namespace App\Http\Controllers\Protocolo;

use App\Http\Controllers\Controller;
use App\Models\ProtocoloAssinaturaPedido;
use App\Models\ProtocoloDocumento;
use App\Models\ProtocoloProcesso;
use App\Models\ProtocoloPublicacao;
use App\Models\ProtocoloRelacionamento;
use App\Models\Regional;
use App\Models\User;
use App\Services\Protocolo\FerramentasService;
use App\Services\Protocolo\ProtocoloService;
use DomainException;
use Illuminate\Http\Request;

/** Ferramentas do Protocolo no estilo do SEI: assinatura em bloco, publicação, relacionar/anexar, ciência, acompanhamento, anotação */
class FerramentasController extends Controller
{
    public function __construct(private FerramentasService $ferramentas, private ProtocoloService $protocolo)
    {
    }

    // ------------------------------------------------ Assinatura

    public function paraAssinar(Request $request)
    {
        return view('protocolo.para-assinar', ['itens' => $this->ferramentas->paraAssinar($request->user())]);
    }

    public function assinarEmBloco(Request $request)
    {
        $dados = $request->validate([
            'documentos' => ['required', 'array', 'min:1'],
            'documentos.*' => ['integer'],
            'senha' => ['required', 'string'],
            'cargo' => ['nullable', 'string', 'max:120'],
        ], ['documentos.required' => 'Marque os documentos que vai assinar.', 'senha.required' => 'Digite sua senha para assinar.']);

        try {
            [$ok, $falhas] = $this->ferramentas->assinarEmBloco($request->user(), $dados['documentos'], $dados['senha'], $dados['cargo'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $msg = count($ok) . ' documento(s) assinado(s)' . ($ok ? ': ' . implode(', ', $ok) : '') . '.';
        if ($falhas) {
            $msg .= ' Não assinados: ' . collect($falhas)->map(fn ($m, $n) => "{$n} ({$m})")->join('; ');
        }

        return back()->with($falhas ? 'error' : 'success', $msg);
    }

    public function pedirAssinatura(Request $request, ProtocoloDocumento $documento)
    {
        $dados = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'cargo' => ['nullable', 'string', 'max:120'],
            'mensagem' => ['nullable', 'string', 'max:500'],
        ], ['user_id.required' => 'Escolha quem vai assinar.']);

        return $this->fazer(fn () => $this->ferramentas->pedirAssinatura($request->user(), $documento, User::findOrFail($dados['user_id']),
            $dados['cargo'] ?? null, $dados['mensagem'] ?? null), 'Pedido de assinatura enviado. O documento aparece na lista "Para assinar" da pessoa.');
    }

    public function cancelarPedido(Request $request, ProtocoloAssinaturaPedido $pedido)
    {
        return $this->fazer(fn () => $this->ferramentas->cancelarPedido($request->user(), $pedido), 'Pedido de assinatura cancelado.');
    }

    // ------------------------------------------------ Publicação para os associados

    public function publicar(Request $request, ProtocoloDocumento $documento)
    {
        $dados = $request->validate([
            'titulo' => ['nullable', 'string', 'max:250'],
            'alcance' => ['required', 'in:todos,regional'],
            'regional_id' => ['nullable', 'integer', 'exists:regionais,id'],
            'exige_ciencia' => ['nullable', 'boolean'],
            'no_site' => ['nullable', 'boolean'],
            'canais' => ['nullable', 'array'],
            'canais.*' => ['in:email,whatsapp'],
        ]);

        try {
            $pub = $this->ferramentas->publicar($request->user(), $documento, $dados);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('protocolo.publicacoes.show', $pub)->with('success', "Publicado para {$pub->total_destinatarios} associado(s).");
    }

    public function publicacao(Request $request, ProtocoloPublicacao $publicacao)
    {
        abort_unless($this->protocolo->podeVer($request->user(), $publicacao->processo), 403);
        $filtro = $request->input('filtro', 'todos');

        $lista = $publicacao->destinatarios()->with('associado:id,nome,cpf,regional_id')
            ->when($filtro === 'cientes', fn ($q) => $q->whereNotNull('ciente_em'))
            ->when($filtro === 'pendentes', fn ($q) => $q->whereNull('ciente_em'))
            ->when($filtro === 'nao_viram', fn ($q) => $q->whereNull('visualizado_em'));

        if ($request->input('formato') === 'csv') {
            $linhas = $lista->orderBy('id')->get();

            return response()->streamDownload(function () use ($linhas) {
                $f = fopen('php://output', 'w');
                fwrite($f, "\xEF\xBB\xBF");
                fputcsv($f, ['Associado', 'CPF', 'Visualizou em', 'Ciência em'], ';');
                foreach ($linhas as $l) {
                    fputcsv($f, [$l->associado?->nome, $l->associado?->cpf, $l->visualizado_em?->format('d/m/Y H:i'), $l->ciente_em?->format('d/m/Y H:i')], ';');
                }
                fclose($f);
            }, "ciencia-publicacao-{$publicacao->id}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('protocolo.publicacao', [
            'pub' => $publicacao->load('documento', 'processo', 'autor:id,name', 'regional'),
            'lista' => $lista->orderByRaw('ciente_em IS NULL')->orderBy('id')->paginate(50)->withQueryString(),
            'filtro' => $filtro,
            'contagem' => [
                'viram' => $publicacao->destinatarios()->whereNotNull('visualizado_em')->count(),
                'cientes' => $publicacao->destinatarios()->whereNotNull('ciente_em')->count(),
            ],
            'podePublicar' => $this->ferramentas->podePublicar($request->user(), $publicacao->documento),
        ]);
    }

    public function retirar(Request $request, ProtocoloPublicacao $publicacao)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:500']], ['motivo.required' => 'Informe o motivo.']);

        return $this->fazer(fn () => $this->ferramentas->retirarPublicacao($request->user(), $publicacao, $dados['motivo']), 'Publicação retirada. Os associados não a veem mais.');
    }

    // ------------------------------------------------ Relacionar e anexar

    public function relacionar(Request $request, ProtocoloProcesso $processo)
    {
        $dados = $request->validate(['numero' => ['required', 'string', 'max:20'], 'motivo' => ['nullable', 'string', 'max:500']],
            ['numero.required' => 'Informe o número do processo.']);

        return $this->fazer(fn () => $this->ferramentas->relacionar($request->user(), $processo, $dados['numero'], $dados['motivo'] ?? null), 'Processos relacionados.');
    }

    public function desfazerRelacionamento(Request $request, ProtocoloRelacionamento $relacionamento)
    {
        return $this->fazer(fn () => $this->ferramentas->desfazerRelacionamento($request->user(), $relacionamento), 'Relacionamento desfeito.');
    }

    public function anexar(Request $request, ProtocoloProcesso $processo)
    {
        $dados = $request->validate(['numero' => ['required', 'string', 'max:20'], 'motivo' => ['nullable', 'string', 'max:500']],
            ['numero.required' => 'Informe o número do processo a anexar.']);
        $unidade = $this->unidade($request, $processo);

        return $this->fazer(fn () => $this->ferramentas->anexar($request->user(), $processo, $unidade, $dados['numero'], $dados['motivo'] ?? null),
            'Processo anexado. Ele passa a tramitar dentro deste.');
    }

    public function desanexar(Request $request, ProtocoloProcesso $processo)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:500']], ['motivo.required' => 'Informe o motivo.']);
        $unidade = $this->unidade($request, $processo->anexadoA ?? $processo);

        return $this->fazer(fn () => $this->ferramentas->desanexar($request->user(), $processo, $unidade, $dados['motivo']), 'Processo desanexado e reaberto no seu setor.');
    }

    // ------------------------------------------------ Ciência, acompanhamento, anotação

    public function ciencia(Request $request, ProtocoloProcesso $processo)
    {
        $doc = $request->filled('documento_id') ? ProtocoloDocumento::findOrFail((int) $request->documento_id) : null;
        $unidade = ProtocoloController::unidadeAtual($request, $this->protocolo, $processo);

        return $this->fazer(fn () => $this->ferramentas->darCiencia($request->user(), $processo, $doc, $unidade), 'Ciência registrada.');
    }

    public function acompanhar(Request $request, ProtocoloProcesso $processo)
    {
        try {
            $agora = $this->ferramentas->alternarAcompanhamento($request->user(), $processo, $request->input('observacao'));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $agora ? 'Processo incluído no seu acompanhamento especial.' : 'Processo retirado do seu acompanhamento especial.');
    }

    public function anotar(Request $request, ProtocoloProcesso $processo)
    {
        $dados = $request->validate(['texto' => ['nullable', 'string', 'max:2000'], 'prioridade' => ['nullable', 'boolean']]);
        $unidade = $this->unidade($request, $processo);

        return $this->fazer(fn () => $this->ferramentas->anotar($request->user(), $processo, $unidade, $dados['texto'] ?? null, (bool) ($dados['prioridade'] ?? false)),
            blank($dados['texto'] ?? null) ? 'Anotação apagada.' : 'Anotação do setor salva.');
    }

    // ------------------------------------------------ Funções no processo e campos a mais

    public function designar(Request $request, ProtocoloProcesso $processo)
    {
        $dados = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'funcao_id' => ['required', 'integer', 'exists:protocolo_funcoes,id'],
            'ato' => ['nullable', 'string', 'max:200'],
        ], ['user_id.required' => 'Escolha a pessoa.', 'funcao_id.required' => 'Escolha a função.']);

        return $this->fazer(fn () => $this->ferramentas->designar($request->user(), $processo, User::findOrFail($dados['user_id']),
            \App\Models\ProtocoloFuncao::findOrFail($dados['funcao_id']), $dados['ato'] ?? null), 'Designação registrada. A pessoa já vê o processo no Protocolo.');
    }

    public function revogarDesignacao(Request $request, \App\Models\ProtocoloDesignacao $designacao)
    {
        return $this->fazer(fn () => $this->ferramentas->revogarDesignacao($request->user(), $designacao, $request->input('motivo')), 'Designação revogada.');
    }

    public function salvarCampos(Request $request, ProtocoloProcesso $processo)
    {
        $unidade = $this->unidade($request, $processo);
        try {
            $this->protocolo->exigirAbertoNaUnidade($request->user(), $processo, $unidade);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
        $this->ferramentas->gravarCampos($processo, (array) $request->input('campos', []), false, $request->user());

        return back()->with('success', 'Dados do processo salvos.');
    }

    // ------------------------------------------------

    private function unidade(Request $request, ProtocoloProcesso $processo)
    {
        $u = ProtocoloController::unidadeAtual($request, $this->protocolo, $processo);
        abort_unless($u, 403, 'Você não faz parte de nenhum setor do protocolo.');

        return $u;
    }

    private function fazer(callable $acao, string $sucesso)
    {
        try {
            $acao();
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', $sucesso);
    }
}
