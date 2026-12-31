<?php

namespace App\Http\Controllers\Video;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\Juridico\Caso;
use App\Models\Regional;
use App\Models\Reuniao\Participante;
use App\Models\Reuniao\Reuniao;
use App\Models\Reuniao\Votacao;
use App\Models\User;
use App\Services\Ia\ConectorFerramentas;
use App\Services\Video\GravacaoService;
use App\Services\Video\ReuniaoService;
use App\Services\Video\VideoService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Reuniões por vídeo fechadas (Diretoria, setor/regional, convênio e Jurídico), com convidados de dentro e de fora */
class ReuniaoController extends Controller
{
    public function __construct(private ReuniaoService $reunioes)
    {
    }

    // ================================================================= gestão (equipe)

    public function index(Request $r)
    {
        $u = $r->user();
        $tipos = $this->reunioes->tiposQuePodeMarcar($u);
        $lista = $this->reunioes->visiveis($u)->orderByRaw("CASE status WHEN 'aberta' THEN 0 WHEN 'agendada' THEN 1 ELSE 2 END")
            ->orderByDesc('inicio_previsto')->orderByDesc('id')->paginate(20);
        abort_if($tipos === [] && $lista->total() === 0 && !$r->user()->hasAnyRole(['presidente', 'presidente_deliberativo']), 403);

        return view('video.reunioes.index', [
            'lista' => $lista, 'tipos' => $tipos,
            // Reunião preparada pelo Claude (conector): só preenche o formulário; quem marca é a pessoa
            'preparada' => ConectorFerramentas::reuniaoPreparada($u, $r->query('preparada')), 'pediuPreparada' => $r->filled('preparada'),
            'setores' => $this->reunioes->setoresDe($u),
            'casos' => in_array('juridico', $tipos, true) ? $this->reunioes->casosDe($u)->orderByDesc('id')->limit(300)->get(['id', 'numero', 'titulo']) : collect(),
            'regionais' => Regional::orderByDesc('matriz')->orderBy('nome')->get(['id', 'nome']),
            'usoGravacoes' => $u->hasAnyRole(['presidente', 'presidente_deliberativo']) ? app(GravacaoService::class)->uso() : null,
            'servidorProprio' => (bool) config('services.video.servidor_reunioes'),
        ]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'titulo' => 'required_unless:tipo,saude|nullable|string|max:200',
            'associado_cpf' => 'required_if:tipo,saude|nullable|string|max:20',
            'atendido' => 'nullable|in:titular,dependente',
            'dependente_nome' => 'nullable|string|max:200',
            'parentesco' => 'nullable|string|max:50',
            'dependente_cpf' => 'nullable|string|max:20',
            'tipo' => ['required', Rule::in(array_keys(Reuniao::TIPOS))],
            'pauta' => 'nullable|string|max:5000',
            'unidade_id' => 'nullable|integer',
            'regional_id' => 'nullable|integer|exists:regionais,id',
            'caso_id' => 'nullable|integer',
            'inicio_previsto' => 'nullable|date',
            'modo' => 'required|in:sistema,ampla',
            'link_externo' => 'nullable|string|max:500',
            'gravacao_permitida' => 'nullable|boolean',
        ]);
        try {
            $reuniao = $this->reunioes->criar($r->user(), $d);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('reunioes.show', $reuniao)->with('success', $reuniao->privada()
            ? 'Atendimento marcado. O associado foi avisado; se o atendido for dependente, o código dele está abaixo.'
            : 'Reunião marcada. Agora convide os participantes.');
    }

    public function show(Request $r, Reuniao $reuniao)
    {
        $u = $r->user();
        abort_unless($this->reunioes->podeVer($u, $reuniao), 403);
        $gestor = $this->reunioes->podeGerir($u, $reuniao);
        $reuniao->load(['participantes.user', 'votacoes' => fn ($q) => $q->withCount('votos')->orderBy('id'), 'caso', 'unidade', 'regional', 'criador']);

        // Sugestões de convidados: o setor da reunião, ou os responsáveis e associados do caso
        $sugestoes = collect();
        if ($gestor && !$reuniao->encerrada()) {
            if ($reuniao->unidade) {
                $sugestoes = $reuniao->unidade->usuarios()->orderBy('name')->get();
            } elseif ($reuniao->caso) {
                $assoc = $reuniao->caso->associados()->pluck('associados.id');
                $sugestoes = $reuniao->caso->responsaveis()->orderBy('name')->get()
                    ->merge(User::whereIn('associado_id', $assoc)->orderBy('name')->get());
            } elseif ($reuniao->tipo === 'diretoria') {
                $sugestoes = User::role(['presidente', 'presidente_deliberativo', 'membro_setor'])->orderBy('name')->get();
            }
            $sugestoes = $sugestoes->unique('id')->reject(fn ($s) => $reuniao->participantes->contains('user_id', $s->id))->values();
        }

        return view('video.reunioes.show', ['reuniao' => $reuniao, 'gestor' => $gestor, 'sugestoes' => $sugestoes, 'servico' => $this->reunioes]);
    }

    private function gerir(Request $r, Reuniao $reuniao): void
    {
        abort_unless($this->reunioes->podeGerir($r->user(), $reuniao), 403);
    }

    private function responder(Request $r, callable $acao, string $ok)
    {
        try {
            $acao();
        } catch (DomainException $e) {
            return $r->expectsJson() ? response()->json(['erro' => $e->getMessage()], 422) : back()->withInput()->with('error', $e->getMessage());
        }

        return $r->expectsJson() ? response()->json(['ok' => true, 'mensagem' => $ok]) : back()->with('success', $ok);
    }

    public function convidarUsuario(Request $r, Reuniao $reuniao)
    {
        $this->gerir($r, $reuniao);
        $d = $r->validate(['busca' => 'nullable|string|max:150', 'usuarios' => 'nullable|array', 'usuarios.*' => 'integer']);
        $convidados = collect();
        if (!empty($d['usuarios'])) {
            $convidados = User::whereIn('id', $d['usuarios'])->get();
        }
        if (!empty($d['busca'])) {
            $busca = trim($d['busca']);
            $cpf = preg_replace('/\D/', '', $busca);
            $achado = User::where('email', $busca)->first();
            if (!$achado && strlen($cpf) === 11) {
                $assoc = Associado::withoutGlobalScopes()->where('cpf', $cpf)->orWhere('cpf', \App\Helpers\CpfHelper::formatar($cpf))->value('id');
                $achado = $assoc ? User::where('associado_id', $assoc)->first() : null;
            }
            if (!$achado) {
                return back()->withInput()->with('error', 'Nenhum usuário do sistema com esse e-mail ou CPF. Se a pessoa não tem acesso ao sistema, convide como "convidado de fora".');
            }
            $convidados->push($achado);
        }
        if ($convidados->isEmpty()) {
            return back()->with('error', 'Escolha quem convidar.');
        }

        return $this->responder($r, fn () => $convidados->each(fn ($c) => $this->reunioes->convidarUsuario($r->user(), $reuniao, $c)),
            $convidados->count() === 1 ? 'Convite enviado a ' . $convidados->first()->name . '.' : $convidados->count() . ' convites enviados.');
    }

    public function convidarExterno(Request $r, Reuniao $reuniao)
    {
        $this->gerir($r, $reuniao);
        $d = $r->validate(['nome' => 'required|string|max:200', 'cpf' => 'nullable|string|max:20', 'telefone' => 'nullable|string|max:20']);
        try {
            $p = $this->reunioes->convidarExterno($r->user(), $reuniao, $d['nome'], $d['cpf'] ?? null, $d['telefone'] ?? null);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', "Convite criado para {$p->nome}. Código: {$p->codigo_convite}. Envie o convite abaixo por WhatsApp ou e-mail.")->with('convite_novo', $p->id);
    }

    public function retirar(Request $r, Reuniao $reuniao, Participante $participante)
    {
        $this->gerir($r, $reuniao);
        abort_unless($participante->reuniao_id === $reuniao->id, 404);

        return $this->responder($r, fn () => $this->reunioes->retirar($r->user(), $reuniao, $participante), 'Participante retirado da reunião.');
    }

    public function admitir(Request $r, Reuniao $reuniao, Participante $participante)
    {
        $this->gerir($r, $reuniao);
        abort_unless($participante->reuniao_id === $reuniao->id, 404);
        $aceitar = $r->input('acao', 'aceitar') !== 'recusar';

        return $this->responder($r, fn () => $aceitar ? $this->reunioes->admitir($r->user(), $reuniao, $participante) : $this->reunioes->recusar($r->user(), $reuniao, $participante),
            $aceitar ? $participante->nomeExibido() . ' entrou na reunião.' : 'Entrada recusada.');
    }

    public function criarVotacao(Request $r, Reuniao $reuniao)
    {
        $this->gerir($r, $reuniao);
        $d = $r->validate(['pergunta' => 'required|string|max:500', 'opcoes' => 'required|string|max:2000', 'modo' => 'required|in:nominal,secreto']);

        return $this->responder($r, fn () => $this->reunioes->criarVotacao($r->user(), $reuniao, $d['pergunta'], preg_split('/\r?\n/', $d['opcoes']), $d['modo']),
            'Votação aberta: aparece agora na tela de quem está na reunião.');
    }

    public function encerrarVotacao(Request $r, Reuniao $reuniao, Votacao $votacao)
    {
        $this->gerir($r, $reuniao);
        abort_unless($votacao->reuniao_id === $reuniao->id, 404);

        return $this->responder($r, fn () => $this->reunioes->encerrarVotacao($r->user(), $votacao), 'Votação encerrada.');
    }

    public function ata(Request $r, Reuniao $reuniao)
    {
        $this->gerir($r, $reuniao);
        $d = $r->validate(['ata' => 'nullable|string|max:60000']);

        return $this->responder($r, fn () => $this->reunioes->salvarAta($r->user(), $reuniao, $d['ata'] ?? null), 'Ata salva.');
    }

    public function encerrar(Request $r, Reuniao $reuniao)
    {
        $this->gerir($r, $reuniao);
        $this->reunioes->encerrar($r->user(), $reuniao);

        return redirect()->route('reunioes.show', $reuniao)->with('success', $reuniao->privada()
            ? 'Atendimento encerrado.'
            : 'Reunião encerrada. Os códigos de presença foram gerados e o relatório já pode ser emitido.');
    }

    public function relatorio(Request $r, Reuniao $reuniao)
    {
        $this->gerir($r, $reuniao);
        abort_if($reuniao->privada(), 404);
        abort_unless($reuniao->encerrada(), 403, 'O relatório fica disponível depois que a reunião é encerrada.');
        $this->reunioes->emitirRelatorio($r->user(), $reuniao);
        $reuniao->refresh()->load(['participantes.user', 'votacoes.votos.participante', 'caso', 'unidade', 'criador']);

        return view('video.reunioes.relatorio', ['reuniao' => $reuniao, 'emissor' => User::find($reuniao->relatorio_por)]);
    }

    public function pedirGravacao(Request $r, Reuniao $reuniao)
    {
        $this->gerir($r, $reuniao);

        return $this->responder($r, fn () => $this->reunioes->pedirGravacao($r->user(), $reuniao), 'Pedido de gravação enviado a todos os presentes.');
    }

    public function pedaco(Request $r, Reuniao $reuniao)
    {
        $r->validate(['pedaco' => 'required|file|max:51200']);

        return $this->responder($r, fn () => $this->reunioes->receberPedaco($r->user(), $reuniao, $r->file('pedaco'), $r->boolean('inicio')), 'ok');
    }

    public function pararGravacao(Request $r, Reuniao $reuniao)
    {
        $this->gerir($r, $reuniao);
        $this->reunioes->pararGravacao($r->user(), $reuniao);

        return $r->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', 'Gravação encerrada.');
    }

    public function excluirGravacao(Request $r, Reuniao $reuniao, int $n, GravacaoService $gravacoes)
    {
        abort_unless($gravacoes->podeExcluir($r->user(), $reuniao), 403);
        $d = $r->validate(['motivo' => ['required', 'string', 'min:5', 'max:200']], ['motivo.*' => 'Escreva o motivo da exclusão (de 5 a 200 letras).']);
        try {
            $gravacoes->excluir($r->user(), $reuniao, $n, $d['motivo']);
        } catch (DomainException $e) {
            return redirect()->route('reunioes.show', $reuniao)->with('error', $e->getMessage());
        }

        return redirect()->route('reunioes.show', $reuniao)->with('success', 'Gravação excluída.');
    }

    public function gravacao(Request $r, Reuniao $reuniao, GravacaoService $gravacoes)
    {
        $this->gerir($r, $reuniao);
        $n = max(1, $r->integer('n', 1));
        $gravacao = $reuniao->gravacoesSalvas()[$n - 1] ?? null;
        abort_unless((bool) $gravacao, 404);
        if (!$gravacoes->existe($reuniao, $n)) {
            return response()->view('video.gravacao-indisponivel', ['gravacao' => $gravacao, 'detalhes' => true,
                'excluir' => $gravacoes->podeExcluir($r->user(), $reuniao) ? route('reunioes.gravacao.excluir', [$reuniao, $n]) : null], 404);
        }
        app(\App\Services\AuditoriaService::class)->registrar('baixou', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $reuniao->id,
            'recurso_descricao' => "Gravação {$n}: " . $reuniao->descricaoAuditoria()]);

        return response()->stream(fn () => app(VideoService::class)->transmitirGravacao($reuniao, $n), 200, ['Content-Type' => 'video/webm', 'Cache-Control' => 'private, no-store']);
    }

    // ================================================================= sala (convidados de dentro e de fora)

    /** Quem está nesta página: o usuário logado convidado ou o convidado de fora (guardado na sessão) */
    private function participanteAtual(Request $r, Reuniao $reuniao): ?Participante
    {
        if ($u = $r->user()) {
            $p = $reuniao->participantes()->where('user_id', $u->id)->first();
            if ($p) {
                return $p;
            }
        }
        $id = $r->session()->get('reuniao_participante.' . $reuniao->id);

        return $id ? $reuniao->participantes()->where('externo', true)->whereKey($id)->first() : null;
    }

    public function sala(Request $r, Reuniao $reuniao)
    {
        $p = $this->participanteAtual($r, $reuniao);
        $gestor = $r->user() && $this->reunioes->podeGerir($r->user(), $reuniao);
        if ($reuniao->encerrada()) {
            return view('video.reunioes.fim', ['reuniao' => $reuniao, 'p' => $p, 'gestor' => $gestor]);
        }
        // Ainda não aceitou o aviso (ou é convidado de fora sem sessão): tela de entrada
        if (!$p || !$p->ciente_em || in_array($p->status, ['convidado', 'removido', 'recusado'], true)
            || ($reuniao->gravacao === 'gravando' && $p->aceitou_gravacao !== true)) {
            return view('video.reunioes.entrar', ['reuniao' => $reuniao, 'p' => $p, 'logadoConvidado' => $p && !$p->externo]);
        }

        return view('video.reunioes.sala', [
            'reuniao' => $reuniao, 'p' => $p, 'gestor' => $gestor,
            'ice' => app(VideoService::class)->iceServers(),
            'ultimoSinal' => (int) \App\Models\Reuniao\Sinal::where('reuniao_id', $reuniao->id)->max('id'),
        ]);
    }

    public function entrar(Request $r, Reuniao $reuniao)
    {
        $d = $r->validate([
            'nome' => 'nullable|string|max:200', 'cpf' => 'nullable|string|max:20', 'codigo' => 'nullable|string|max:20',
            'ciente' => 'nullable', 'gravacao' => 'nullable|in:sim,nao',
        ]);
        $ciente = $r->boolean('ciente');
        $aceitaGravacao = isset($d['gravacao']) ? $d['gravacao'] === 'sim' : null;
        try {
            if ($r->user() && $reuniao->participantes()->where('user_id', $r->user()->id)->exists()) {
                $this->reunioes->entrarUsuario($r->user(), $reuniao, $ciente, $aceitaGravacao, $r->ip());
            } else {
                if (empty($d['nome']) || empty($d['cpf']) || empty($d['codigo'])) {
                    throw new DomainException('Informe seu nome completo, seu CPF e o código do convite.');
                }
                $p = $this->reunioes->entrarExterno($reuniao, $d['nome'], $d['cpf'], $d['codigo'], $ciente, $aceitaGravacao, $r->ip());
                $r->session()->put('reuniao_participante.' . $reuniao->id, $p->id);
            }
        } catch (DomainException $e) {
            return back()->withInput($r->except('cpf'))->with('error', $e->getMessage());
        }

        return redirect()->route('reuniao.sala', $reuniao->codigo);
    }

    private function exigirParticipante(Request $r, Reuniao $reuniao): Participante
    {
        $p = $this->participanteAtual($r, $reuniao);
        abort_unless($p && $p->ciente_em && in_array($p->status, ['espera', 'admitido'], true), 403);

        return $p;
    }

    public function estado(Request $r, Reuniao $reuniao)
    {
        $p = $this->participanteAtual($r, $reuniao);
        abort_unless($p && $p->ciente_em, 403);
        $gestor = $r->user() && $this->reunioes->podeGerir($r->user(), $reuniao);

        return response()->json($this->reunioes->estado($reuniao, $p, (int) $r->query('depois', 0), $gestor));
    }

    public function sinal(Request $r, Reuniao $reuniao)
    {
        $p = $this->exigirParticipante($r, $reuniao);
        $d = $r->validate(['tipo' => 'required|in:pronto,oferta,resposta,ice,tela', 'para' => 'nullable|integer', 'dados' => 'nullable|string|max:60000']);
        try {
            $this->reunioes->sinal($reuniao, $p, $d['para'] ?? null, $d['tipo'], $d['dados'] ?? null);
        } catch (DomainException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    public function votar(Request $r, Reuniao $reuniao, Votacao $votacao)
    {
        $p = $this->exigirParticipante($r, $reuniao);
        $d = $r->validate(['opcao' => 'required|string|max:200']);
        try {
            $voto = $this->reunioes->votar($reuniao, $p, $votacao, $d['opcao']);
        } catch (DomainException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'codigo' => $voto->codigo]);
    }

    public function responderGravacao(Request $r, Reuniao $reuniao)
    {
        $p = $this->exigirParticipante($r, $reuniao);
        try {
            $this->reunioes->responderGravacao($reuniao, $p, $r->boolean('aceito'));
        } catch (DomainException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    public function sair(Request $r, Reuniao $reuniao)
    {
        if ($p = $this->participanteAtual($r, $reuniao)) {
            $this->reunioes->sair($reuniao, $p);
        }
        if ($r->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return $r->user() ? redirect()->route('reunioes.index')->with('success', 'Você saiu da reunião.')
            : redirect()->route('reuniao.sala', $reuniao->codigo);
    }
}
