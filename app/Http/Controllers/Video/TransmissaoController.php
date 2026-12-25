<?php

namespace App\Http\Controllers\Video;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Video\Presenca;
use App\Models\Video\Transmissao;
use App\Services\AuditoriaService;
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
        $linhas = $transmissao->presencas()->with(['associado', 'user'])->orderBy('entrou_em')->get();
        $csv = "Nome;Matrícula;Entrou;Última vez visto\n" . $linhas->map(fn ($p) => implode(';', [
            str_replace(';', ',', $p->associado?->nome ?? $p->user?->name), $p->associado?->matricula, $p->entrou_em->format('d/m/Y H:i'), $p->visto_em->format('d/m/Y H:i'),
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

    public function assistir(Request $r, Transmissao $transmissao)
    {
        abort_if($transmissao->status === 'cancelada', 404);
        $this->marcarPresenca($r, $transmissao);

        return view('video.assistir', ['t' => $transmissao, 'publica' => false]);
    }

    public function presenca(Request $r, Transmissao $transmissao)
    {
        $this->marcarPresenca($r, $transmissao);

        return response()->json(['ok' => true, 'status' => $transmissao->fresh()->status]);
    }

    private function marcarPresenca(Request $r, Transmissao $t): void
    {
        if (!$t->lista_presenca || $t->status !== 'ao_vivo') {
            return;
        }
        $p = Presenca::firstOrNew(['transmissao_id' => $t->id, 'user_id' => $r->user()->id]);
        if (!$p->exists) {
            $p->fill(['associado_id' => $r->user()->associado_id, 'entrou_em' => now()]);
        }
        $p->visto_em = now();
        $p->save();
    }

    public function publica(Transmissao $transmissao)
    {
        abort_unless($transmissao->publico === 'aberto' && $transmissao->status !== 'cancelada', 404);

        return view('video.assistir', ['t' => $transmissao, 'publica' => true]);
    }
}
