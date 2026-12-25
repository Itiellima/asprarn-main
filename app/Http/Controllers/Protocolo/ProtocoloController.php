<?php

namespace App\Http\Controllers\Protocolo;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\ProtocoloProcesso;
use App\Models\ProtocoloTipo;
use App\Models\ProtocoloUnidade;
use App\Models\User;
use App\Services\Protocolo\ProtocoloService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Protocolo ASPRA – equipe (caixa do setor, abertura e tramitação) */
class ProtocoloController extends Controller
{
    public function __construct(private ProtocoloService $servico)
    {
    }

    /**
     * Setor em que o usuário está trabalhando.
     * Num processo: o setor do usuário onde o processo está aberto (se houver).
     * Na caixa: o escolhido na sessão; senão, o primeiro com processo novo; senão, o primeiro.
     */
    public static function unidadeAtual(Request $request, ProtocoloService $servico, ?ProtocoloProcesso $processo = null): ?ProtocoloUnidade
    {
        $minhas = $servico->unidadesDo($request->user());

        if ($processo) {
            $abertas = $processo->abertoEm()->pluck('protocolo_unidades.id');
            $daqui = $minhas->whereIn('id', $abertas);
            if ($daqui->isNotEmpty()) {
                return $daqui->firstWhere('id', $request->session()->get('protocolo_unidade_id')) ?? $daqui->first();
            }
            $passou = $minhas->whereIn('id', $processo->tramitou()->pluck('protocolo_unidades.id'));
            if ($passou->isNotEmpty()) {
                return $passou->first();
            }
            // Designado no processo (comissão): age no setor onde o processo está aberto
            if ($servico->designacao($request->user(), $processo) && $abertas->isNotEmpty()) {
                return ProtocoloUnidade::find($abertas->first());
            }
        }

        $escolhida = $minhas->firstWhere('id', $request->session()->get('protocolo_unidade_id'));
        if ($escolhida) {
            return $escolhida;
        }

        $comNovos = \Illuminate\Support\Facades\DB::table('protocolo_processo_unidade')
            ->whereIn('unidade_id', $minhas->pluck('id'))->whereNull('recebido_em')->value('unidade_id');

        return $minhas->firstWhere('id', $comNovos) ?? $minhas->first();
    }

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($this->servico->ehEquipe($user) || \App\Models\ProtocoloDesignacao::ativas()->where('user_id', $user->id)->exists(), 403, 'Você não faz parte de nenhum setor do protocolo.');

        $unidade = self::unidadeAtual($request, $this->servico);
        $aba = $request->input('aba', 'caixa');
        $minhas = $this->servico->unidadesDo($user);

        // Caixa: um setor, todos os meus setores, ou (Presidência: supervisão de todos os órgãos, Estatuto art. 33, "e" e "f") todos os setores
        $presidencia = $user->hasAnyRole(ProtocoloService::PRESIDENCIA);
        $visao = $request->input('visao', $request->session()->get('protocolo_visao', 'setor'));
        if (!in_array($visao, ['setor', 'meus', 'todos'], true) || ($visao === 'todos' && !$presidencia) || ($visao === 'meus' && $minhas->isEmpty())) {
            $visao = $presidencia ? 'todos' : 'setor';
        }
        $request->session()->put('protocolo_visao', $visao);

        // Quem foi designado em processos (comissão, sindicância...) e não tem setor cai direto na lista dele
        if ($aba === 'caixa' && $minhas->isEmpty() && !$presidencia && \App\Models\ProtocoloDesignacao::ativas()->where('user_id', $user->id)->exists()) {
            $aba = 'designados';
        }
        if ($aba === 'designados') {
            $ids = \App\Models\ProtocoloDesignacao::ativas()->where('user_id', $user->id)->pluck('processo_id');
            $processos = ProtocoloProcesso::with('tipo', 'interessado:id,nome', 'abertoEm')->whereIn('id', $ids)->latest('updated_at')->paginate(25)->withQueryString();
            $listaTitulo = 'Processos em que fui designado(a)';
            $aba = 'pesquisa';
        } elseif ($aba === 'acompanhamento') {
            // Acompanhamento especial: processos que a pessoa marcou com a estrela, estejam onde estiverem
            $ids = \Illuminate\Support\Facades\DB::table('protocolo_acompanhamentos')->where('user_id', $user->id)->pluck('processo_id');
            $processos = $this->servico->visiveis($user)->with('tipo', 'interessado:id,nome', 'abertoEm')
                ->whereIn('protocolo_processos.id', $ids)->latest('updated_at')->paginate(25)->withQueryString();
            $listaTitulo = 'Acompanhamento especial';
            $aba = 'pesquisa';
        } elseif ($request->filled('q') || $aba === 'pesquisa') {
            $termo = trim((string) $request->q);
            $processos = $this->servico->visiveis($user)
                ->with('tipo', 'interessado:id,nome', 'abertoEm')
                ->when($termo !== '', fn ($q) => $q->where(fn ($q) => $q
                    ->where('numero', 'like', "%{$termo}%")
                    ->orWhere('assunto', 'like', "%{$termo}%")
                    ->orWhere('interessado_nome', 'like', "%{$termo}%")
                    // CPF comparado só pelos dígitos: há CPFs gravados com máscara no cadastro
                    ->orWhereHas('interessado', fn ($a) => $a->where('nome', 'like', "%{$termo}%")
                        ->orWhereRaw("REPLACE(REPLACE(REPLACE(cpf, '.', ''), '-', ''), ' ', '') = ?", [preg_replace('/\D/', '', $termo) ?: '-']))))
                ->latest()->paginate(25)->withQueryString();
            $aba = 'pesquisa';
        } else {
            // Ids dos setores da caixa (null = todos os setores)
            $setores = match ($visao) {
                'todos' => null,
                'meus' => $minhas->pluck('id')->all(),
                default => $unidade ? [$unidade->id] : [],
            };
            $processos = $setores === []
                ? collect()
                : ProtocoloProcesso::with('tipo', 'interessado:id,nome', 'abertoEm')
                    ->whereHas('abertoEm', fn ($q) => $setores === null ? $q : $q->whereIn('protocolo_unidades.id', $setores))
                    ->get()
                    // Uma linha por setor onde o processo está aberto (pode estar em mais de um ao mesmo tempo)
                    ->flatMap(fn ($p) => $p->abertoEm
                        ->filter(fn ($u) => $setores === null || in_array($u->id, $setores, true))
                        ->map(function ($u) use ($p) {
                            $linha = clone $p;
                            $linha->pivotAqui = $u->pivot;
                            $linha->setorAqui = $u;

                            return $linha;
                        }))
                    ->sortByDesc(fn ($p) => $p->pivotAqui->enviado_em)
                    ->values();
        }

        $contagem = $processos instanceof \Illuminate\Support\Collection ? [
            'recebidos' => $processos->filter(fn ($p) => !$p->pivotAqui->recebido_em)->count(),
            'atrasados' => $processos->filter(fn ($p) => $p->pivotAqui->prazo && \Carbon\Carbon::parse($p->pivotAqui->prazo)->isPast())->count(),
            'interessado' => $processos->where('aguardando_interessado', true)->count(),
        ] : null;

        return view('protocolo.index', [
            'unidade' => $unidade,
            'minhas' => $minhas,
            'visao' => $visao,
            'presidencia' => $presidencia,
            'processos' => $processos,
            'aba' => $aba,
            'contagem' => $contagem,
            'listaTitulo' => $listaTitulo ?? null,
            'temDesignacao' => \App\Models\ProtocoloDesignacao::ativas()->where('user_id', $user->id)->exists(),
            'paraAssinar' => app(\App\Services\Protocolo\FerramentasService::class)->paraAssinar($user)->count(),
            'anotacoes' => $unidade ? \App\Models\ProtocoloAnotacao::where('unidade_id', $unidade->id)->pluck('prioridade', 'processo_id') : collect(),
        ]);
    }

    public function trocarUnidade(Request $request)
    {
        $escolha = (string) $request->input('unidade_id');
        if (in_array($escolha, ['meus', 'todos'], true)) {
            abort_if($escolha === 'todos' && !$request->user()->hasAnyRole(ProtocoloService::PRESIDENCIA), 403);
            $request->session()->put('protocolo_visao', $escolha);

            return redirect()->route('protocolo.index');
        }
        $id = (int) $escolha;
        abort_unless($request->user()->unidadesProtocolo()->whereKey($id)->exists(), 403);
        $request->session()->put('protocolo_unidade_id', $id);
        $request->session()->put('protocolo_visao', 'setor');

        return redirect()->route('protocolo.index');
    }

    public function create(Request $request)
    {
        $unidade = self::unidadeAtual($request, $this->servico);
        if (!$unidade) {
            return redirect()->route('protocolo.index')->with('error', 'Para abrir processo você precisa fazer parte de um setor do protocolo.');
        }

        return view('protocolo.create', [
            'unidade' => $unidade,
            'tipos' => ProtocoloTipo::where('ativo', true)->with(['campos' => fn ($q) => $q->where('ativo', true)])->orderBy('nome')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $unidade = self::unidadeAtual($request, $this->servico);
        abort_unless($unidade, 403);

        $dados = $request->validate([
            'tipo_id' => ['required', 'integer', 'exists:protocolo_tipos,id'],
            'assunto' => ['required', 'string', 'max:250'],
            'especificacao' => ['nullable', 'string', 'max:3000'],
            'cpf_interessado' => ['nullable', 'string', 'max:20'],
            'interessado_nome' => ['nullable', 'string', 'max:200'],
            'nivel_acesso' => ['required', Rule::in(array_keys(ProtocoloProcesso::NIVEIS))],
        ]);

        if (filled($dados['cpf_interessado'] ?? null)) {
            $cpf = preg_replace('/\D/', '', $dados['cpf_interessado']);
            // Compara só os dígitos: há CPFs gravados com máscara no cadastro (ex.: 042.811.530-07)
            $associado = Associado::withoutGlobalScopes()
                ->whereRaw("REPLACE(REPLACE(REPLACE(cpf, '.', ''), '-', ''), ' ', '') = ?", [$cpf])->first();
            if (!$associado) {
                return back()->withInput()->with('error', 'Nenhum associado com esse CPF. Deixe o CPF em branco e escreva o nome do interessado.');
            }
            $dados['interessado_associado_id'] = $associado->id;
        }

        $ferramentas = app(\App\Services\Protocolo\FerramentasService::class);
        $campos = (array) $request->input('campos', []);
        $ferramentas->validarCampos((int) $dados['tipo_id'], $campos);

        try {
            $p = $this->servico->abrir($request->user(), $unidade, $dados);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $ferramentas->gravarCampos($p, $campos);

        return redirect()->route('protocolo.show', $p)->with('success', "Processo {$p->numero} aberto.");
    }

    public function show(Request $request, ProtocoloProcesso $processo)
    {
        $user = $request->user();
        abort_unless($this->servico->podeVer($user, $processo), 403, 'Você não tem acesso a este processo.');

        $processo->load('tipo', 'interessado:id,nome,cpf', 'unidadeGeradora', 'autor:id,name', 'abertoEm', 'tramitou',
            'documentos.assinaturas', 'documentos.unidade', 'documentos.autor:id,name', 'andamentos', 'credenciados:id,name',
            'anexadoA', 'anexados.tipo', 'anexados.documentos', 'publicacoes', 'ciencias.usuario:id,name', 'ciencias.unidade:id,sigla',
            'tipo.campos', 'camposValores', 'designacoes.usuario:id,name', 'designacoes.funcao', 'designacoes.autor:id,name');

        $unidade = self::unidadeAtual($request, $this->servico, $processo);
        $abertoAqui = $unidade && $processo->abertoEm->contains('id', $unidade->id);

        return view('protocolo.show', [
            'p' => $processo,
            'unidade' => $unidade,
            'abertoAqui' => $abertoAqui,
            'pivotAqui' => $abertoAqui ? $processo->abertoEm->firstWhere('id', $unidade->id)->pivot : null,
            'podeReabrir' => $unidade && !$abertoAqui && $processo->tramitou->contains('id', $unidade->id),
            'destinos' => ProtocoloUnidade::where('ativa', true)->when($unidade, fn ($q) => $q->whereKeyNot($unidade->id))->orderBy('sigla')->get(),
            'usuarios' => $processo->nivel_acesso === 'sigiloso' ? User::orderBy('name')->get(['id', 'name']) : collect(),
            // Ferramentas no estilo do SEI
            'relacionados' => $processo->relacionados(),
            'jaDeuCiencia' => $processo->ciencias->whereNull('documento_id')->contains('user_id', $user->id),
            'acompanha' => app(\App\Services\Protocolo\FerramentasService::class)->acompanha($user, $processo),
            // Designar funções (sindicância, PAD, comissões): a Presidência ou quem é de um setor onde o processo está aberto
            'podeDesignar' => $user->hasAnyRole(ProtocoloService::PRESIDENCIA) || ($abertoAqui && $user->unidadesProtocolo()->whereKey($unidade->id)->exists()),
            'funcoes' => \App\Models\ProtocoloFuncao::where('ativo', true)->orderBy('ordem')->get(),
            // Pode ser qualquer usuário (inclusive associado sem perfil da equipe: ganha o perfil "comissao")
            'pessoasDesignaveis' => User::orderBy('name')->get(['id', 'name']),
            'anotacao' => $unidade ? \App\Models\ProtocoloAnotacao::with('autor:id,name')->where('processo_id', $processo->id)->where('unidade_id', $unidade->id)->first() : null,
        ]);
    }

    public function receber(Request $request, ProtocoloProcesso $processo)
    {
        return $this->agir($request, $processo, fn ($u, $un) => $this->servico->receber($u, $processo, $un), 'Processo recebido no setor.');
    }

    public function enviar(Request $request, ProtocoloProcesso $processo)
    {
        $dados = $request->validate([
            'destinos' => ['required', 'array', 'min:1'],
            'destinos.*' => ['integer', 'exists:protocolo_unidades,id'],
            'despacho' => ['nullable', 'string', 'max:3000'],
            'prazo_dias' => ['nullable', 'integer', 'min:1', 'max:365'],
            'manter_aberto' => ['nullable', 'boolean'],
            'visivel_interessado' => ['nullable', 'boolean'],
        ], ['destinos.required' => 'Escolha para qual setor enviar.']);

        return $this->agir($request, $processo, fn ($u, $un) => $this->servico->enviar($u, $processo, $un, $dados['destinos'], $dados['despacho'] ?? null,
            $dados['prazo_dias'] ?? null, (bool) ($dados['manter_aberto'] ?? false), (bool) ($dados['visivel_interessado'] ?? false)), 'Processo enviado.', voltarParaCaixa: !($dados['manter_aberto'] ?? false));
    }

    public function concluir(Request $request, ProtocoloProcesso $processo)
    {
        $dados = $request->validate(['observacao' => ['nullable', 'string', 'max:2000'], 'visivel_interessado' => ['nullable', 'boolean']]);

        return $this->agir($request, $processo, fn ($u, $un) => $this->servico->concluirNaUnidade($u, $processo, $un, $dados['observacao'] ?? null,
            (bool) ($dados['visivel_interessado'] ?? false)), 'Processo concluído no setor.', voltarParaCaixa: true);
    }

    public function reabrir(Request $request, ProtocoloProcesso $processo)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:2000']], ['motivo.required' => 'Informe o motivo da reabertura.']);

        return $this->agir($request, $processo, fn ($u, $un) => $this->servico->reabrir($u, $processo, $un, $dados['motivo']), 'Processo reaberto no seu setor.');
    }

    public function sobrestar(Request $request, ProtocoloProcesso $processo)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:2000']], ['motivo.required' => 'Informe o motivo do sobrestamento.']);

        return $this->agir($request, $processo, fn ($u, $un) => $this->servico->sobrestar($u, $processo, $un, $dados['motivo']), 'Processo sobrestado.');
    }

    public function retomar(Request $request, ProtocoloProcesso $processo)
    {
        return $this->agir($request, $processo, fn ($u, $un) => $this->servico->retomar($u, $processo, $un), 'Processo retomado.');
    }

    public function diligencia(Request $request, ProtocoloProcesso $processo)
    {
        $dados = $request->validate([
            'pedido' => ['required', 'string', 'min:5', 'max:3000'],
            'prazo_dias' => ['required', 'integer', 'min:1', 'max:90'],
        ], ['pedido.required' => 'Escreva o que o interessado precisa enviar ou esclarecer.']);

        return $this->agir($request, $processo, fn ($u, $un) => $this->servico->diligencia($u, $processo, $un, $dados['pedido'], (int) $dados['prazo_dias']),
            'Pedido enviado ao interessado. Ele vê e responde na área do associado.');
    }

    public function credenciar(Request $request, ProtocoloProcesso $processo)
    {
        $dados = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);

        return $this->agir($request, $processo, fn ($u, $un) => $this->servico->credenciar($u, $processo, $un, User::findOrFail($dados['user_id'])), 'Credencial concedida.');
    }

    public function nivel(Request $request, ProtocoloProcesso $processo)
    {
        $dados = $request->validate(['nivel_acesso' => ['required', Rule::in(array_keys(ProtocoloProcesso::NIVEIS))]]);

        return $this->agir($request, $processo, fn ($u, $un) => $this->servico->mudarNivel($u, $processo, $un, $dados['nivel_acesso']), 'Nível de acesso alterado.');
    }

    private function agir(Request $request, ProtocoloProcesso $processo, callable $acao, string $sucesso, bool $voltarParaCaixa = false)
    {
        $unidade = self::unidadeAtual($request, $this->servico, $processo);
        if (!$unidade) {
            return back()->with('error', 'Você não faz parte de nenhum setor do protocolo.');
        }

        try {
            $acao($request->user(), $unidade);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $voltarParaCaixa
            ? redirect()->route('protocolo.index')->with('success', "{$sucesso} ({$processo->numero})")
            : back()->with('success', $sucesso);
    }
}
