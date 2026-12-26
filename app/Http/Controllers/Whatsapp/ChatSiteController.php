<?php

namespace App\Http\Controllers\Whatsapp;

use App\Http\Controllers\Controller;
use App\Models\Whatsapp\Canal;
use App\Models\Whatsapp\Conversa;
use App\Services\Whatsapp\AtendimentoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Chat do site: o visitante (ou o associado logado) conversa com a equipe.
 * Usa o mesmo atendimento do WhatsApp: robô que se apresenta como sistema, fila do setor,
 * atendente identificado pelo nome e transferência de setor/atendente pela equipe.
 * O visitante é reconhecido só pelo token da conversa (guardado no navegador dele).
 */
class ChatSiteController extends Controller
{
    public function __construct(private AtendimentoService $atendimento) {}

    private function canal(): ?Canal
    {
        return Canal::where('tipo', 'site')->where('ativo', true)->first();
    }

    public function iniciar(Request $r): JsonResponse
    {
        if (filled($r->input('website'))) { // campo escondido: só robô de spam preenche
            return response()->json(['erro' => 'Não foi possível iniciar.'], 422);
        }
        $canal = $this->canal();
        if (!$canal) {
            return response()->json(['erro' => 'O chat está desligado no momento. Use o WhatsApp ou o telefone da ASPRA.'], 503);
        }
        $user = $r->user();
        $d = $r->validate([
            'nome' => [$user ? 'nullable' : 'required', 'string', 'min:3', 'max:120'],
            'cpf' => [$user ? 'nullable' : 'required', 'string', 'max:14', new \App\Rules\CpfValido()],
            'chamar_de' => [$user ? 'nullable' : 'required', 'string', 'min:2', 'max:60'],
            'email' => ['nullable', 'email', 'max:190'],
            'telefone' => ['nullable', 'string', 'max:30'],
            'mensagem' => ['required', 'string', 'max:2000'],
            'aceite' => [$user ? 'nullable' : 'accepted'],
        ], ['nome.required' => 'Diga seu nome completo.', 'nome.min' => 'Diga seu nome completo.', 'cpf.required' => 'Informe seu CPF.', 'chamar_de.required' => 'Diga como prefere ser chamado(a).', 'mensagem.required' => 'Escreva sua mensagem.', 'aceite.accepted' => 'Para conversar, marque que leu o aviso de privacidade.']);

        $c = $this->atendimento->receberDoSite($canal, null, ['texto' => $d['mensagem'], 'nome' => $d['nome'] ?? null, 'cpf' => $user ? null : ($d['cpf'] ?? null), 'chamar_de' => $d['chamar_de'] ?? null,
            'email' => $d['email'] ?? null, 'telefone' => $d['telefone'] ?? null, 'user' => $user]);

        return response()->json(['token' => $c->token] + $this->estado($c, 0));
    }

    public function mensagens(Request $r, string $token): JsonResponse
    {
        $c = $this->conversa($token);

        return response()->json($this->estado($c, (int) $r->query('depois', 0)));
    }

    public function enviar(Request $r, string $token): JsonResponse
    {
        $c = $this->conversa($token);
        if (!$c->aberta()) {
            return response()->json(['erro' => 'Este atendimento foi encerrado. Comece uma nova conversa.'] + $this->estado($c, 0), 409);
        }
        $d = $r->validate(['texto' => ['required', 'string', 'max:2000']]);
        $this->atendimento->receberDoSite($c->canal, $c, ['texto' => $d['texto']]);

        return response()->json($this->estado($c->fresh(), (int) $r->input('depois', 0)));
    }

    private function conversa(string $token): Conversa
    {
        abort_unless(strlen($token) === 48, 404);

        return Conversa::where('origem', 'site')->where('token', $token)->firstOrFail();
    }

    /** O que o navegador do visitante mostra: só as mensagens trocadas (notas e registros internos não saem) */
    private function estado(Conversa $c, int $depois): array
    {
        $c->loadMissing(['fila', 'atendente', 'canal.filas']);

        return [
            'numero' => $c->numero,
            'status' => $c->status,
            'na_frente' => $c->status === 'fila' ? $this->atendimento->posicaoNaFila($c) : null,
            'situacao' => match ($c->status) {
                'robo' => 'Atendimento automático (sistema)',
                'fila' => 'Aguardando o setor ' . ($c->fila?->nome ?? '') . ' · ' . $this->atendimento->textoDaFila($c),
                'atendimento' => 'Em atendimento com ' . ($c->atendente?->name ?? 'a equipe') . ($c->fila ? ' – ' . $c->fila->nome : ''),
                default => 'Atendimento encerrado',
            },
            'opcoes' => $c->status === 'robo'
                ? $c->canal->filas->where('ativa', true)->sortBy('pivot.opcao')->map(fn ($f) => ['opcao' => (string) $f->pivot->opcao, 'nome' => $f->nome])->values()
                : [],
            'mensagens' => $c->mensagens()->whereIn('direcao', ['entrada', 'saida'])->where('id', '>', $depois)->limit(200)->get()
                ->map(fn ($m) => [
                    'id' => $m->id,
                    'de' => $m->direcao === 'entrada' ? 'voce' : ($m->user_id ? 'equipe' : 'robo'),
                    'autor' => $m->direcao === 'entrada' ? 'Você' : ($m->user_id ? $m->autor_nome : 'Atendimento automático (sistema)'),
                    'texto' => $m->texto,
                    'hora' => $m->created_at?->format('d/m H:i'),
                ])->values(),
        ];
    }
}
