<?php

namespace App\Http\Controllers\Controle;

use App\Http\Controllers\Controller;
use App\Models\AssinaturaDocumento;
use App\Models\AssinaturaSignatario;
use App\Models\PrestacaoContas;
use App\Models\User;
use App\Services\Assinaturas\AssinaturaService;
use App\Services\Assinaturas\RukSignClient;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

class AssinaturaController extends Controller
{
    public function __construct(private AssinaturaService $servico)
    {
    }

    public function index(Request $request)
    {
        $this->exigirGestor($request);

        $documentos = AssinaturaDocumento::with('signatarios', 'criador:id,name')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->latest()->paginate(20)->withQueryString();

        return view('assinaturas.index', [
            'documentos' => $documentos,
            'rukConfigurada' => app(RukSignClient::class)->configurado(),
            'minhasPendentes' => $this->servico->pendentesDoUsuario($request->user()),
        ]);
    }

    /** Documentos que o usuário logado precisa assinar no gov.br */
    public function minhas(Request $request)
    {
        return view('assinaturas.minhas', ['pendentes' => $this->servico->pendentesDoUsuario($request->user())]);
    }

    public function create(Request $request)
    {
        $this->exigirGestor($request);

        $sugestao = ['titulo' => '', 'descricao' => '', 'signatarios' => [], 'origem' => null];

        // Vindo de uma prestação de contas: sugere título e quem assina
        if ($request->filled('prestacao')) {
            $p = PrestacaoContas::findOrFail($request->prestacao);
            $sugestao['titulo'] = 'Prestação de contas – ' . $p->competenciaDescricao();
            $sugestao['descricao'] = 'Balancete mensal da ASPRA PM/RN, código de conferência ' . $p->codigoVerificacao();
            $sugestao['origem'] = $p;
            $sugestao['signatarios'] = $p->assinaturasValidas()->with('usuario')->get()
                ->filter(fn ($a) => $a->usuario)->unique('user_id')
                ->map(fn ($a) => ['user_id' => $a->user_id, 'nome' => $a->usuario->name, 'email' => $a->usuario->email])->values()->all();
        }

        return view('assinaturas.create', [
            'sugestao' => $sugestao,
            'usuarios' => User::orderBy('name')->get(['id', 'name', 'email']),
            'rukConfigurada' => app(RukSignClient::class)->configurado(),
        ]);
    }

    public function store(Request $request)
    {
        $this->exigirGestor($request);

        // A tela sempre manda todas as linhas; as vazias (sem usuário, nome, e-mail nem celular) são descartadas
        // antes de validar. O papel e as caixas não contam: o papel sempre vem preenchido.
        $request->merge(['signatarios' => collect((array) $request->input('signatarios', []))
            ->filter(fn ($s) => is_array($s) && collect(['user_id', 'nome', 'email', 'telefone'])->contains(fn ($c) => filled($s[$c] ?? null)))
            ->values()->all()]);

        $dados = $request->validate([
            'titulo' => ['required', 'string', 'max:200'],
            'descricao' => ['nullable', 'string', 'max:1000'],
            'provedor' => ['required', Rule::in(array_keys(AssinaturaDocumento::PROVEDORES))],
            'arquivo' => ['required', 'file', 'max:10240'],
            'seguir_ordem' => ['nullable', 'boolean'],
            'certificado_ruk' => ['nullable', 'boolean'],
            'verificacao' => ['nullable', Rule::in(array_keys(AssinaturaDocumento::VERIFICACOES))],
            'prestacao_id' => ['nullable', 'integer', 'exists:prestacoes_contas,id'],
            'signatarios' => ['required', 'array', 'min:1', 'max:20'],
            'signatarios.*.user_id' => ['nullable', 'integer', 'exists:users,id'],
            'signatarios.*.nome' => ['required_without:signatarios.*.user_id', 'nullable', 'string', 'max:150'],
            'signatarios.*.email' => ['nullable', 'email', 'max:150'],
            'signatarios.*.telefone' => ['nullable', 'string', 'max:20'],
            'signatarios.*.papel' => ['nullable', Rule::in(array_keys(AssinaturaSignatario::PAPEIS))],
            'signatarios.*.whatsapp' => ['nullable', 'boolean'],
            'signatarios.*.usar_certificado' => ['nullable', 'boolean'],
        ], [
            'arquivo.required' => 'Anexe o PDF a ser assinado.',
            'arquivo.max' => 'O PDF pode ter no máximo 10 MB.',
            'arquivo.uploaded' => 'O PDF não chegou ao servidor. Ele pode ter mais de 10 MB.',
            'signatarios.required' => 'Informe pelo menos um signatário.',
            'signatarios.min' => 'Informe pelo menos um signatário.',
            'signatarios.max' => 'No máximo 20 signatários por documento.',
            'signatarios.*.user_id.exists' => 'Signatário :position: o usuário escolhido não existe mais.',
            'signatarios.*.nome.required_without' => 'Signatário :position: escolha um usuário ou informe o nome da pessoa de fora.',
            'signatarios.*.nome.max' => 'Signatário :position: o nome pode ter no máximo 150 caracteres.',
            'signatarios.*.email.email' => 'Signatário :position: o e-mail não é válido.',
            'signatarios.*.email.max' => 'Signatário :position: o e-mail pode ter no máximo 150 caracteres.',
            'signatarios.*.telefone.max' => 'Signatário :position: o celular pode ter no máximo 20 caracteres.',
        ]);

        // Completa nome e e-mail a partir do usuário escolhido
        $signatarios = collect($dados['signatarios'])
            ->filter(fn ($s) => filled($s['user_id'] ?? null) || filled($s['nome'] ?? null))
            ->map(function ($s) {
                if (filled($s['user_id'] ?? null)) {
                    $u = User::find($s['user_id']);
                    $s['nome'] = ($s['nome'] ?? null) ?: $u->name;
                    $s['email'] = ($s['email'] ?? null) ?: $u->email;
                }

                return $s;
            })->values()->all();

        $origem = !empty($dados['prestacao_id']) ? PrestacaoContas::find($dados['prestacao_id']) : null;

        try {
            $doc = $this->servico->criar($request->user(), $dados, $request->file('arquivo'), $signatarios, $origem);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('assinaturas.show', $doc)
            ->with('success', 'Documento preparado. Confira os signatários e clique em "Enviar para assinatura".');
    }

    public function show(Request $request, AssinaturaDocumento $assinatura)
    {
        $assinatura->load('signatarios.user:id,name', 'criador:id,name', 'origem');
        abort_unless(AssinaturaService::podeVer($request->user(), $assinatura), 403);

        return view('assinaturas.show', [
            'doc' => $assinatura,
            'gestor' => AssinaturaService::podeGerenciar($request->user()),
            'proximo' => $assinatura->provedor === 'govbr' ? $assinatura->proximoGovbr() : null,
        ]);
    }

    public function enviar(Request $request, AssinaturaDocumento $assinatura)
    {
        $this->exigirGestor($request);

        return $this->executar(fn () => $this->servico->enviar($assinatura->load('signatarios'), $request->user()),
            $assinatura->provedor === 'ruk'
                ? 'Enviado à RUK. Os signatários recebem o pedido por e-mail/WhatsApp. O sistema confere a cada 15 minutos e guarda o PDF assinado quando todos assinarem.'
                : 'Liberado para assinatura pelo gov.br. Cada signatário vê o documento em "Minhas assinaturas".');
    }

    public function atualizar(Request $request, AssinaturaDocumento $assinatura)
    {
        $this->exigirGestor($request);

        try {
            $status = $this->servico->sincronizar($assinatura->load('signatarios'));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Consulta feita na RUK: ' . (AssinaturaDocumento::STATUS[$status][0] ?? $status) . '.');
    }

    public function lembrete(Request $request, AssinaturaDocumento $assinatura)
    {
        $this->exigirGestor($request);

        return $this->executar(fn () => $this->servico->lembrete($assinatura), 'Lembrete reenviado pela RUK a quem ainda não assinou.');
    }

    public function destroy(Request $request, AssinaturaDocumento $assinatura)
    {
        $this->exigirGestor($request);

        try {
            $this->servico->excluirRascunho($assinatura);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('assinaturas.index')->with('success', "Rascunho \"{$assinatura->titulo}\" excluído.");
    }

    public function enviarGovbr(Request $request, AssinaturaDocumento $assinatura, AssinaturaSignatario $signatario)
    {
        abort_unless($signatario->assinatura_documento_id === $assinatura->id, 404);
        $request->validate(['arquivo' => ['required', 'file', 'max:10240']], [
            'arquivo.required' => 'Anexe o PDF assinado no gov.br.',
            'arquivo.max' => 'O PDF pode ter no máximo 10 MB.',
            'arquivo.uploaded' => 'O PDF não chegou ao servidor. Ele pode ter mais de 10 MB.',
        ]);

        return $this->executar(fn () => $this->servico->receberGovbr($signatario, $request->file('arquivo'), $request->user()),
            'Assinatura recebida e guardada.');
    }

    /** Baixa: original, atual (última versão), assinado ou auditoria */
    public function baixar(Request $request, AssinaturaDocumento $assinatura, string $versao)
    {
        $assinatura->load('signatarios');
        abort_unless(AssinaturaService::podeVer($request->user(), $assinatura), 403);

        $caminho = match ($versao) {
            'original' => $assinatura->arquivo_original,
            'atual' => $assinatura->arquivoAtual(),
            'assinado' => $assinatura->arquivo_assinado,
            'auditoria' => $assinatura->arquivo_auditoria,
            default => null,
        };

        abort_unless($caminho && Storage::disk(AssinaturaService::DISCO)->exists($caminho), 404);

        $nome = str($assinatura->titulo)->slug() . '-' . $versao . '.pdf';

        return Storage::disk(AssinaturaService::DISCO)->download($caminho, $nome);
    }

    public function testarConexao(Request $request, RukSignClient $ruk)
    {
        $this->exigirGestor($request);

        try {
            $dono = $ruk->testar();
            $plano = $ruk->statusConta();
        } catch (Throwable $e) {
            return back()->with('error', 'Conexão com a RUK: ' . $e->getMessage());
        }

        $nome = $dono['name'] ?? $dono['nome'] ?? $dono['email'] ?? 'conta identificada';
        $ativo = $plano['active'] ?? $plano['ativo'] ?? $plano['has_active_plan'] ?? $plano['valor'] ?? null;

        return back()->with('success', "Conexão com a RUK funcionando ({$nome}). Plano: "
            . ($ativo === null ? json_encode($plano, JSON_UNESCAPED_UNICODE) : ($ativo ? 'ativo' : 'INATIVO')) . '.');
    }

    // ------------------------------------------------------------------

    private function exigirGestor(Request $request): void
    {
        abort_unless(AssinaturaService::podeGerenciar($request->user()), 403);
    }

    private function executar(callable $acao, string $sucesso)
    {
        try {
            $acao();
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $sucesso);
    }
}
