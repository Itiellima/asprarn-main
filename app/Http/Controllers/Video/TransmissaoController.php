<?php

namespace App\Http\Controllers\Video;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Video\Presenca;
use App\Models\Video\Transmissao;
use App\Services\AuditoriaService;
use App\Services\Video\AssembleiaService;
use App\Services\Avisos\AvisoService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Transmissões ao vivo (assembleias, reuniões, movimentos). A imagem sai por uma plataforma de transmissão
 * (YouTube "não listado" ou outra), que ajusta a qualidade à internet de quem assiste e guarda a gravação;
 * o sistema mostra o vídeo só para associados logados (ou para todos, se for aberta) e registra a presença.
 */
class TransmissaoController extends Controller
{
    public function podeGerir(User $u): bool
    {
        return $u->hasAnyRole(['presidente', 'presidente_deliberativo', 'moderador'])
            || ($u->hasRole('membro_setor') && $u->unidadesProtocolo()->whereIn('sigla', ['SEC', 'DRP', 'ASSIMP'])->exists());
    }

    // ---------------------------------------------------------------- equipe

    public function index(Request $r)
    {
        abort_unless($this->podeGerir($r->user()), 403);

        return view('video.transmissoes', ['lista' => Transmissao::withCount('presencas')->orderByDesc('inicio_previsto')->limit(50)->get()]);
    }

    public function salvar(Request $r, ?Transmissao $transmissao = null)
    {
        abort_unless($this->podeGerir($r->user()), 403);
        $d = $r->validate([
            'titulo' => ['required', 'string', 'max:200'],
            'descricao' => ['nullable', 'string', 'max:3000'],
            'tipo' => ['required', Rule::in(array_keys(Transmissao::TIPOS))],
            'publico' => ['required', Rule::in(['associados', 'aberto'])],
            'inicio_previsto' => ['required', 'date'],
            'status' => ['nullable', Rule::in(array_keys(Transmissao::STATUS))],
            'link_ao_vivo' => ['nullable', 'url', 'max:500'],
            'link_gravacao' => ['nullable', 'url', 'max:500'],
        ]);
        $d['lista_presenca'] = $r->boolean('lista_presenca');
        if ($transmissao && $transmissao->exists) {
            $transmissao->update($d);
        } else {
            $transmissao = Transmissao::create($d + ['criada_por' => $r->user()->id, 'status' => 'agendada']);
        }
        app(AuditoriaService::class)->registrar('transmissao_salva', ['id' => $transmissao->id, 'titulo' => $transmissao->titulo, 'status' => $transmissao->status], $r->user());

        return back()->with('success', 'Transmissão salva.');
    }

    /** Aviso aos associados com o link (segue as preferências de WhatsApp/e-mail de cada um) */
    public function avisar(Request $r, Transmissao $transmissao)
    {
        abort_unless($this->podeGerir($r->user()), 403);
        $quando = $transmissao->status === 'ao_vivo' ? 'está AO VIVO agora' : 'será transmitida em ' . $transmissao->inicio_previsto->format('d/m/Y \à\s H:i');
        $total = app(AvisoService::class)->enviar($r->user(), [
            'titulo' => Transmissao::TIPOS[$transmissao->tipo] . ': ' . $transmissao->titulo,
            'mensagem' => "A transmissão \"{$transmissao->titulo}\" {$quando}. Assista pela Minha Página → Transmissões.",
            'tipo' => 'expediente', 'alcance' => 'todos', 'link' => route('minha-area.transmissao', $transmissao),
        ]);

        return back()->with('success', "Aviso enviado a {$total} associado(s).");
    }

    public function presencas(Request $r, Transmissao $transmissao)
    {
        abort_unless($this->podeGerir($r->user()), 403);
        $linhas = $transmissao->presencas()->whereNotNull('ciente_em')->with(['associado', 'user'])->orderBy('entrou_em')->get();
        $csv = "Nome;Matrícula;Entrou;Última vez visto;Minutos;Código\n" . $linhas->map(fn ($p) => implode(';', [
            str_replace(';', ',', $p->associado?->nome ?? $p->user?->name), $p->associado?->matricula, $p->entrou_em->format('d/m/Y H:i'), $p->visto_em->format('d/m/Y H:i'), $p->minutos, $p->codigo,
        ]))->join("\n");

        return response("\xEF\xBB\xBF" . $csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="presenca-transmissao-' . $transmissao->id . '.csv"']);
    }

    // ---------------------------------------------------------------- associado e público

    public function lista(Request $r)
    {
        return view('video.minhas-transmissoes', ['lista' => Transmissao::whereIn('status', ['agendada', 'ao_vivo', 'encerrada'])
            ->orderByRaw("case status when 'ao_vivo' then 0 when 'agendada' then 1 else 2 end")->orderByDesc('inicio_previsto')->limit(30)->get()]);
    }

    public function assistir(Request $r, Transmissao $transmissao, AssembleiaService $assembleia)
    {
        abort_if($transmissao->status === 'cancelada', 404);
        $presenca = $assembleia->presenca($r->user(), $transmissao);

        return view('video.assistir', [
            't' => $transmissao, 'publica' => false, 'presenca' => $presenca,
            // Com lista de presença ao vivo, o associado vê o aviso e só entra depois de aceitar
            'precisaAceitar' => $transmissao->lista_presenca && $transmissao->status === 'ao_vivo' && !$presenca,
            'meusVotos' => \App\Models\Video\Voto::whereIn('votacao_id', $transmissao->votacoes()->select('id'))->where('user_id', $r->user()->id)->with('votacao')->get(),
        ]);
    }

    /** O associado leu o aviso ("sua presença será registrada") e pediu para entrar */
    public function entrar(Request $r, Transmissao $transmissao, AssembleiaService $assembleia)
    {
        $r->validate(['ciente' => 'accepted'], ['ciente.accepted' => 'Marque que está ciente do registro da presença para entrar.']);
        try {
            $p = $assembleia->entrar($r->user(), $transmissao, $r->ip());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('minha-area.transmissao', $transmissao)->with('success', "Presença registrada às {$p->entrou_em->format('H:i')}. Seu código de conferência: {$p->codigo}.");
    }

    /** A página avisa a cada minuto que o associado continua assistindo e busca a votação aberta */
    public function presenca(Request $r, Transmissao $transmissao, AssembleiaService $assembleia)
    {
        $assembleia->continuar($r->user(), $transmissao);
        $votou = \App\Models\Video\Voto::where('user_id', $r->user()->id)->pluck('votacao_id')->all();
        $abertas = $transmissao->votacoes()->where('status', 'aberta')->get()
            ->map(fn ($v) => ['id' => $v->id, 'pergunta' => $v->pergunta, 'opcoes' => $v->opcoes, 'modo' => $v->modo, 'votou' => in_array($v->id, $votou, true),
                'url' => route('minha-area.transmissao.votar', [$transmissao, $v])]);

        return response()->json(['ok' => true, 'status' => $transmissao->fresh()->status, 'votacoes' => $abertas]);
    }

    public function votar(Request $r, Transmissao $transmissao, \App\Models\Video\Votacao $votacao, AssembleiaService $assembleia)
    {
        abort_unless($votacao->transmissao_id === $transmissao->id, 404);
        $d = $r->validate(['opcao' => 'required|string|max:200']);
        try {
            $voto = $assembleia->votar($r->user(), $votacao, $d['opcao']);
        } catch (\DomainException $e) {
            return $r->expectsJson() ? response()->json(['erro' => $e->getMessage()], 422) : back()->with('error', $e->getMessage());
        }
        $msg = "Voto registrado às {$voto->votado_em->format('H:i')}. Código de conferência: {$voto->codigo}.";

        return $r->expectsJson() ? response()->json(['ok' => true, 'mensagem' => $msg, 'codigo' => $voto->codigo]) : back()->with('success', $msg);
    }

    // ---------------------------------------------------------------- painel ao vivo e relatório (equipe)

    public function painel(Request $r, Transmissao $transmissao)
    {
        abort_unless($this->podeGerir($r->user()), 403);
        $transmissao->load(['votacoes' => fn ($q) => $q->withCount('votos')->orderBy('id')]);

        return view('video.painel-assembleia', [
            't' => $transmissao,
            'presentes' => $transmissao->presencas()->whereNotNull('ciente_em')->with(['associado', 'user'])->orderBy('entrou_em')->get(),
        ]);
    }

    public function criarVotacao(Request $r, Transmissao $transmissao, AssembleiaService $assembleia)
    {
        abort_unless($this->podeGerir($r->user()), 403);
        $d = $r->validate(['pergunta' => 'required|string|max:500', 'opcoes' => 'required|string|max:2000', 'modo' => ['required', Rule::in(array_keys(\App\Models\Video\Votacao::MODOS))]]);
        try {
            $assembleia->criarVotacao($r->user(), $transmissao, $d['pergunta'], preg_split('/\r?\n/', $d['opcoes']), $d['modo']);
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Votação criada. Abra quando chegar a hora de votar.');
    }

    public function mudarVotacao(Request $r, Transmissao $transmissao, \App\Models\Video\Votacao $votacao, AssembleiaService $assembleia)
    {
        abort_unless($this->podeGerir($r->user()) && $votacao->transmissao_id === $transmissao->id, 403);
        $acao = $r->validate(['acao' => 'required|in:abrir,encerrar'])['acao'];
        try {
            $acao === 'abrir' ? $assembleia->abrir($r->user(), $votacao) : $assembleia->encerrar($r->user(), $votacao);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $acao === 'abrir' ? 'Votação aberta: aparece agora na tela dos associados presentes.' : 'Votação encerrada.');
    }

    /** Relatório final de presença e votações, para imprimir ou salvar em PDF, com código de conferência */
    public function relatorio(Request $r, Transmissao $transmissao, AssembleiaService $assembleia)
    {
        abort_unless($this->podeGerir($r->user()), 403);
        $assembleia->emitirRelatorio($r->user(), $transmissao);
        $transmissao->refresh()->load(['votacoes' => fn ($q) => $q->orderBy('id'), 'votacoes.votos.associado', 'votacoes.votos.user']);

        return view('video.relatorio-assembleia', [
            't' => $transmissao,
            'presentes' => $transmissao->presencas()->whereNotNull('ciente_em')->with(['associado', 'user'])->orderBy('entrou_em')->get(),
            'emissor' => \App\Models\User::find($transmissao->relatorio_por),
        ]);
    }

    // ---------------------------------------------------------------- conferência pública dos códigos

    public function conferir(Request $r)
    {
        $codigo = strtoupper(trim((string) $r->query('codigo', '')));
        $achado = null;
        if ($codigo !== '') {
            $codigo = preg_replace('/^([A-Z0-9]{4})([A-Z0-9]{4})$/', '$1-$2', str_replace(' ', '', $codigo));
            if ($p = Presenca::where('codigo', $codigo)->with(['transmissao', 'associado', 'user'])->first()) {
                $achado = ['tipo' => 'presenca', 'p' => $p];
            } elseif ($v = \App\Models\Video\Voto::where('codigo', $codigo)->with(['votacao.transmissao', 'associado', 'user'])->first()) {
                $achado = ['tipo' => 'voto', 'v' => $v];
            } elseif ($t = Transmissao::where('codigo_relatorio', $codigo)->withCount(['presencas' => fn ($q) => $q->whereNotNull('ciente_em')])->first()) {
                $achado = ['tipo' => 'relatorio', 't' => $t];
            } elseif ($rp = \App\Models\Reuniao\Participante::where('codigo_presenca', $codigo)->with('reuniao')->first()) {
                $achado = ['tipo' => 'r_presenca', 'p' => $rp];
            } elseif ($rv = \App\Models\Reuniao\Voto::where('codigo', $codigo)->with(['votacao.reuniao', 'participante'])->first()) {
                $achado = ['tipo' => 'r_voto', 'v' => $rv];
            } elseif ($rr = \App\Models\Reuniao\Reuniao::where('codigo_relatorio', $codigo)->withCount(['participantes' => fn ($q) => $q->where('status', 'admitido')])->first()) {
                $achado = ['tipo' => 'r_relatorio', 'r' => $rr];
            } else {
                $achado = ['tipo' => 'nada'];
            }
        }

        return view('video.conferir', ['codigo' => $codigo, 'achado' => $achado]);
    }

    public function publica(Transmissao $transmissao)
    {
        abort_unless($transmissao->publico === 'aberto' && $transmissao->status !== 'cancelada', 404);

        return view('video.assistir', ['t' => $transmissao, 'publica' => true]);
    }
}
