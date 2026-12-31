<?php

namespace App\Http\Controllers\Video;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\Video\Sala;
use App\Services\Video\GravacaoService;
use App\Services\Video\ReuniaoService;
use App\Services\Video\VideoService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Videoatendimento: Minha Página (sala de espera), painel da equipe e a sala da chamada */
class VideoController extends Controller
{
    public function __construct(private VideoService $video) {}

    private function lado(Request $r, Sala $s): string
    {
        $u = $r->user();
        if ($this->video->ehAtendenteDaSala($u, $s)) {
            return 'atendente';
        }
        if ($this->video->ehAssociadoDaSala($u, $s)) {
            return 'associado';
        }
        abort(403, 'Esta sala de atendimento não é sua.');
    }

    // ---------------------------------------------------------------- associado

    public function minhaArea(Request $r)
    {
        $u = $r->user();

        return view('video.minha', [
            'areas' => Sala::AREAS,
            'semPlantonista' => app(\App\Services\Plantao\PlantaoService::class)->avisoSemPlantonista(),
            'naFila' => collect(Sala::AREAS)->map(fn ($n, $a) => $this->video->filaViva($a)->count()),
            'aberta' => Sala::where('user_id', $u->id)->whereIn('status', ['espera', 'chamando', 'em_andamento'])->latest('id')->first()
                ?? Sala::where('associado_id', $u->associado_id)->where('status', 'chamando')->latest('id')->first(),
            'historico' => Sala::with('atendente')->where(fn ($q) => $q->where('user_id', $u->id)->orWhere('associado_id', $u->associado_id ?: 0))
                ->whereIn('status', ['encerrada'])->latest('id')->limit(15)->get(),
        ]);
    }

    /** Chamadas da equipe e reuniões começadas para esta pessoa: o aviso toca em qualquer tela do site */
    public function paraMim(Request $r, ReuniaoService $reunioes): JsonResponse
    {
        return response()->json(['chamadas' => $this->video->chamandoAgora($r->user())->map(fn ($s) => [
            'codigo' => $s->codigo, 'nome' => $s->atendente?->name, 'setor' => $this->video->nomeArea($s->area), 'assunto' => $s->assunto,
        ])->values(), 'reunioes' => $reunioes->chamandoAgora($r->user())->map(fn ($m) => [
            'codigo' => $m->codigo, 'titulo' => $m->privada() ? 'Seu atendimento por vídeo começou' : "A reunião \"{$m->titulo}\" começou",
        ])->values()]);
    }

    public function entrar(Request $r)
    {
        $d = $r->validate(['area' => ['required', Rule::in(array_keys(Sala::AREAS))], 'assunto' => ['nullable', 'string', 'max:300']]);
        $s = $this->video->entrarNaEspera($r->user(), $d['area'], $d['assunto'] ?? null);

        return redirect()->route('video.sala', $s);
    }

    // ---------------------------------------------------------------- equipe

    public function painel(Request $r)
    {
        $areas = $this->video->areasDe($r->user());
        if (!$areas) {
            // Quem não atende nenhum setor por vídeo só atende o Plantão, quando entra de plantão
            return redirect()->route(\Illuminate\Support\Facades\Route::has('plantao.index') ? 'plantao.index' : 'dashboard')
                ->with('error', 'Você não atende chamadas de vídeo agora. Para atender as chamadas do Plantão, clique em "Entrar de plantão".');
        }

        return view('video.painel', [
            'areas' => $areas,
            'filas' => collect($areas)->mapWithKeys(fn ($a) => [$a => $this->video->filaViva($a)]),
            'emAndamento' => Sala::with(['associado', 'atendente'])->whereIn('area', $areas)->whereIn('status', ['chamando', 'em_andamento'])->latest('id')->get(),
            'usoGravacoes' => $r->user()->hasAnyRole(['presidente', 'presidente_deliberativo']) ? app(GravacaoService::class)->uso() : null,
            'recentes' => Sala::with(['associado', 'atendente'])->whereIn('area', $areas)->whereIn('status', ['encerrada'])->latest('id')->limit(25)->get(),
        ]);
    }

    public function filaJson(Request $r): JsonResponse
    {
        $areas = $this->video->areasDe($r->user());

        return response()->json(collect($areas)->mapWithKeys(fn ($a) => [$a => $this->video->filaViva($a)->sortBy('entrou_espera_em')->map(fn ($s) => [
            'codigo' => $s->codigo, 'nome' => $s->associado?->nome ?? $s->usuario?->name, 'assunto' => $s->assunto,
            'espera' => $s->entrou_espera_em->copy()->locale('pt_BR')->diffForHumans(null, true),
        ])->values()]));
    }

    public function atender(Request $r, Sala $sala)
    {
        try {
            $this->video->atender($r->user(), $sala);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('video.sala', $sala);
    }

    public function convidar(Request $r)
    {
        $d = $r->validate(['cpf' => ['required', 'string', 'max:14'], 'area' => ['required', Rule::in(array_keys(Sala::AREAS))], 'assunto' => ['nullable', 'string', 'max:300']]);
        $a = Associado::withoutGlobalScopes()->where('cpf', preg_replace('/\D/', '', $d['cpf']))->first();
        if (!$a) {
            return back()->withInput()->with('error', 'CPF não encontrado entre os associados.');
        }
        try {
            $s = $this->video->convidar($r->user(), $a, $d['area'], $d['assunto'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('video.sala', $s)->with('success', "{$a->nome} foi avisado na Minha Página" . ' (e por WhatsApp/e-mail, se ele deixou marcado). Se estiver com o site aberto, a chamada toca na tela dele enquanto você ficar nesta página.');
    }

    public function anotacoes(Request $r, Sala $sala)
    {
        abort_unless($this->video->ehAtendenteDaSala($r->user(), $sala), 403);
        $sala->update(['anotacoes' => mb_substr((string) $r->input('anotacoes'), 0, 5000)]);

        return response()->json(['ok' => true]);
    }

    // ---------------------------------------------------------------- sala (os dois lados)

    public function sala(Request $r, Sala $sala)
    {
        $lado = $this->lado($r, $sala);

        return view('video.sala', ['s' => $sala->load(['associado', 'atendente']), 'lado' => $lado, 'ice' => $this->video->iceServers()]);
    }

    public function estado(Request $r, Sala $sala): JsonResponse
    {
        return response()->json($this->video->estado($sala, $this->lado($r, $sala), (int) $r->query('depois', 0)));
    }

    public function sinal(Request $r, Sala $sala): JsonResponse
    {
        $d = $r->validate(['tipo' => ['required', Rule::in(['pronto', 'oferta', 'resposta', 'ice', 'midia'])], 'dados' => ['nullable', 'string', 'max:60000']]);
        try {
            $this->video->sinal($sala, $this->lado($r, $sala), $d['tipo'], $d['dados'] ?? null);
        } catch (DomainException $e) {
            return response()->json(['erro' => $e->getMessage()], 409);
        }

        return response()->json(['ok' => true]);
    }

    public function sair(Request $r, Sala $sala)
    {
        $this->video->encerrar($r->user(), $sala, $this->lado($r, $sala));

        return $r->expectsJson() ? response()->json(['ok' => true]) : redirect()->route($this->lado($r, $sala) === 'atendente' ? 'video.painel' : 'minha-area.video')->with('success', 'Atendimento por vídeo encerrado.');
    }

    public function pedirGravacao(Request $r, Sala $sala): JsonResponse
    {
        try {
            $this->video->pedirGravacao($r->user(), $sala);
        } catch (DomainException $e) {
            return response()->json(['erro' => $e->getMessage()], 409);
        }

        return response()->json(['ok' => true]);
    }

    public function consentimento(Request $r, Sala $sala): JsonResponse
    {
        abort_unless($this->lado($r, $sala) === 'associado', 403);
        try {
            $this->video->consentir($r->user(), $sala, $r->boolean('aceito'));
        } catch (DomainException $e) {
            return response()->json(['erro' => $e->getMessage()], 409);
        }

        return response()->json(['ok' => true]);
    }

    public function pedaco(Request $r, Sala $sala): JsonResponse
    {
        $r->validate(['pedaco' => ['required', 'file', 'max:51200']]);
        try {
            $this->video->receberPedaco($r->user(), $sala, $r->file('pedaco'), $r->boolean('inicio'));
        } catch (DomainException $e) {
            return response()->json(['erro' => $e->getMessage()], 409);
        }

        return response()->json(['ok' => true]);
    }

    public function pararGravacao(Request $r, Sala $sala): JsonResponse
    {
        $this->video->pararGravacao($r->user(), $sala);

        return response()->json(['ok' => true]);
    }

    public function excluirGravacao(Request $r, Sala $sala, int $n, GravacaoService $gravacoes)
    {
        abort_unless($gravacoes->podeExcluir($r->user(), $sala), 403);
        $d = $r->validate(['motivo' => ['required', 'string', 'min:5', 'max:200']], ['motivo.*' => 'Escreva o motivo da exclusão (de 5 a 200 letras).']);
        try {
            $gravacoes->excluir($r->user(), $sala, $n, $d['motivo']);
        } catch (DomainException $e) {
            return redirect()->route('video.painel')->with('error', $e->getMessage());
        }

        return redirect()->route('video.painel')->with('success', 'Gravação excluída.');
    }

    public function gravacao(Request $r, Sala $sala, GravacaoService $gravacoes)
    {
        $n = max(1, $r->integer('n', 1));
        $gravacao = $sala->gravacoesSalvas()[$n - 1] ?? null;
        abort_unless($this->video->podeVerGravacao($r->user(), $sala) && $gravacao, 404);
        if (!$gravacoes->existe($sala, $n)) {
            return response()->view('video.gravacao-indisponivel', ['gravacao' => $gravacao, 'detalhes' => $this->video->podeAtender($r->user(), $sala->area),
                'excluir' => $gravacoes->podeExcluir($r->user(), $sala) ? route('video.gravacao.excluir', [$sala, $n]) : null], 404);
        }
        app(\App\Services\AuditoriaService::class)->registrar('video_gravacao_assistida', ['recurso_tipo' => 'Sala', 'recurso_id' => $sala->id,
            'recurso_descricao' => "Gravação {$n}: " . $sala->descricaoAuditoria()], $r->user());

        return response()->stream(fn () => $this->video->transmitirGravacao($sala, $n), 200, ['Content-Type' => 'video/webm', 'Cache-Control' => 'private, no-store']);
    }
}
