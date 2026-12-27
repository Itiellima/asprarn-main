<?php

namespace App\Http\Controllers;

use App\Models\Recado\Conversa;
use App\Models\Recado\Mensagem;
use App\Models\User;
use App\Services\RecadoService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Recados da equipe (conversa rápida dentro do sistema) */
class RecadosController extends Controller
{
    public function __construct(private RecadoService $recados)
    {
    }

    private function exigirEquipe(Request $r): void
    {
        abort_unless($this->recados->ehEquipe($r->user()), 403);
    }

    public function index(Request $r)
    {
        $this->exigirEquipe($r);
        $u = $r->user();
        $this->recados->sincronizarSetores($u);
        $conversas = $this->recados->conversasDe($u);
        $aberta = $r->filled('c') ? $conversas->firstWhere('id', (int) $r->query('c')) : null;

        return view('recados.index', [
            'conversas' => $conversas, 'aberta' => $aberta,
            'equipe' => $this->recados->equipe()->reject(fn ($p) => $p->id === $u->id)->values(),
            'presidencia' => $u->hasAnyRole(['presidente', 'presidente_deliberativo']),
            'administra' => $aberta ? $this->recados->podeAdministrar($u, $aberta) : false,
            'membrosAberta' => $aberta ? $aberta->usuarios()->orderBy('name')->get(['users.id', 'name']) : collect(),
        ]);
    }

    private function responder(Request $r, callable $acao, ?string $ok = null)
    {
        try {
            $res = $acao();
        } catch (DomainException $e) {
            return $r->expectsJson() ? response()->json(['erro' => $e->getMessage()], 422) : back()->with('error', $e->getMessage());
        }

        return $res ?? ($r->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', $ok));
    }

    public function direta(Request $r)
    {
        $this->exigirEquipe($r);
        $d = $r->validate(['user_id' => 'required|integer|exists:users,id']);

        return $this->responder($r, fn () => redirect()->route('recados.index', ['c' => $this->recados->direta($r->user(), User::findOrFail($d['user_id']))->id]));
    }

    public function grupo(Request $r)
    {
        $this->exigirEquipe($r);
        $d = $r->validate(['nome' => 'required|string|max:120', 'membros' => 'required|array|min:1', 'membros.*' => 'integer']);

        return $this->responder($r, fn () => redirect()->route('recados.index', ['c' => $this->recados->criarGrupo($r->user(), $d['nome'], $d['membros'])->id])
            ->with('success', 'Grupo criado.'));
    }

    public function membros(Request $r, Conversa $conversa)
    {
        $this->exigirEquipe($r);
        $d = $r->validate(['user_id' => 'required|integer|exists:users,id', 'acao' => 'required|in:incluir,retirar']);
        $p = User::findOrFail($d['user_id']);

        return $this->responder($r, function () use ($r, $conversa, $p, $d) {
            $d['acao'] === 'incluir' ? $this->recados->incluir($r->user(), $conversa, $p) : $this->recados->retirar($r->user(), $conversa, $p);

            return $p->id === $r->user()->id && $d['acao'] === 'retirar' ? redirect()->route('recados.index')->with('success', 'Você saiu do grupo.') : null;
        }, $d['acao'] === 'incluir' ? "{$p->name} incluído(a) no grupo." : "{$p->name} retirado(a) do grupo.");
    }

    public function silenciar(Request $r, Conversa $conversa)
    {
        $this->exigirEquipe($r);

        return $this->responder($r, fn () => $this->recados->silenciar($r->user(), $conversa, $r->boolean('silenciar')),
            $r->boolean('silenciar') ? 'Conversa silenciada: você não recebe aviso no celular.' : 'Avisos no celular ligados para esta conversa.');
    }

    public function lista(Request $r, Conversa $conversa)
    {
        $this->exigirEquipe($r);
        $u = $r->user();
        try {
            $lista = $this->recados->recados($u, $conversa, (int) $r->query('depois', 0));
        } catch (DomainException $e) {
            abort(403);
        }
        $processos = $this->recados->processosCitados($lista);

        return response()->json([
            'lido_pelo_outro' => $this->recados->lidoPeloOutro($u, $conversa),
            'nao_lidos_total' => $this->recados->naoLidos($u),
            'recados' => $lista->map(fn (Mensagem $m) => [
                'id' => $m->id, 'aviso' => $m->user_id === null, 'meu' => $m->user_id === $u->id,
                'autor' => $m->autor?->name, 'hora' => $m->created_at->format('d/m H:i'), 'importante' => $m->importante,
                'apagada' => (bool) $m->apagada_em, 'texto' => $m->apagada_em ? null : $m->texto,
                'pode_apagar' => $m->user_id === $u->id && !$m->apagada_em && $m->created_at->gte(now()->subMinutes(Mensagem::MINUTOS_PARA_APAGAR)),
                'anexo' => $m->anexo_caminho && !$m->apagada_em ? ['nome' => $m->anexo_nome, 'url' => route('recados.anexo', $m),
                    'imagem' => str_starts_with((string) $m->anexo_tipo, 'image/')] : null,
            ])->values(),
            'processos' => collect($processos)->map(fn ($id) => route('protocolo.show', $id)),
        ]);
    }

    public function enviar(Request $r, Conversa $conversa)
    {
        $this->exigirEquipe($r);
        $r->validate(['texto' => 'nullable|string|max:4000', 'importante' => 'nullable|boolean',
            'anexo' => 'nullable|file|max:' . RecadoService::ANEXO_MAX_KB . '|mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,odt,ods,txt']);

        return $this->responder($r, fn () => ($m = $this->recados->enviar($r->user(), $conversa, $r->input('texto'), $r->boolean('importante'), $r->file('anexo')))
            && $r->expectsJson() ? response()->json(['ok' => true, 'id' => $m->id]) : back(), 'Recado enviado.');
    }

    public function apagar(Request $r, Mensagem $mensagem)
    {
        $this->exigirEquipe($r);

        return $this->responder($r, fn () => $this->recados->apagar($r->user(), $mensagem), 'Recado apagado.');
    }

    public function anexo(Request $r, Mensagem $mensagem)
    {
        $this->exigirEquipe($r);
        try {
            $caminho = $this->recados->caminhoAnexo($r->user(), $mensagem);
        } catch (DomainException $e) {
            abort(404);
        }

        $naTela = str_starts_with((string) $mensagem->anexo_tipo, 'image/') || $mensagem->anexo_tipo === 'application/pdf';

        return Storage::disk(RecadoService::DISCO)->response($caminho, str_replace(['/', '\\'], '-', (string) $mensagem->anexo_nome),
            ['Content-Type' => $mensagem->anexo_tipo ?: 'application/octet-stream'], $naTela ? 'inline' : 'attachment');
    }
}
