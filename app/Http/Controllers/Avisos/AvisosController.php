<?php

namespace App\Http\Controllers\Avisos;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\Notificacao;
use App\Models\Regional;
use App\Services\Avisos\AvisoService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Por onde o associado recebe os avisos (ele mesmo ou a equipe marca) e envio de avisos/divulgações pela equipe */
class AvisosController extends Controller
{
    public function __construct(private AvisoService $avisos) {}

    // ------------------------------------------------------------ associado

    public function meus(Request $r)
    {
        $a = Associado::withoutGlobalScopes()->with('contato')->findOrFail($r->user()->associado_id);
        $doAssociado = fn () => Notificacao::where('associado_id', $a->id);
        // Mostra todos os novos (e completa com os últimos); ao abrir a tela, eles ficam lidos e o contador zera
        $novos = $doAssociado()->where('lida', false)->latest('id')->limit(100)->pluck('id');
        $recentes = $doAssociado()->latest('id')->limit(15)->get()
            ->concat($doAssociado()->whereIn('id', $novos)->get())->unique('id')->sortByDesc('id')->values();
        if ($novos->isNotEmpty()) {
            $doAssociado()->where('lida', false)->where('id', '<=', $novos->max())->update(['lida' => true]);
        }

        return view('avisos.meus', [
            'a' => $a,
            'telefone' => app(\App\Services\AutomacaoService::class)->telefone($a),
            'recentes' => $recentes,
            'novos' => $novos->all(),
            'aparelhos' => \App\Models\PushInscricao::where('user_id', $r->user()->id)->count(),
            'chaveApp' => config('services.webpush.publica'),
        ]);
    }

    public function salvarMeus(Request $r)
    {
        $a = Associado::withoutGlobalScopes()->findOrFail($r->user()->associado_id);
        $this->avisos->salvarPreferencias($a, $r->only(['aviso_whatsapp', 'aviso_email', 'aviso_divulgacoes', 'aviso_app']), $r->user());

        return back()->with('success', 'Pronto! Suas preferências de avisos foram salvas.');
    }

    // ------------------------------------------------------------ equipe

    public function preferenciasDoAssociado(Request $r, Associado $associado)
    {
        abort_unless($this->avisos->podeGerir($r->user()), 403);
        $this->avisos->salvarPreferencias($associado, $r->only(['aviso_whatsapp', 'aviso_email', 'aviso_divulgacoes', 'aviso_app']), $r->user());

        return back()->with('success', 'Preferências de avisos do associado salvas.');
    }

    public function index(Request $r)
    {
        abort_unless($this->avisos->podeGerir($r->user()), 403);

        return view('avisos.index', [
            'regionais' => Regional::orderBy('nome')->get(['id', 'nome']),
            'enviados' => Notificacao::selectRaw('titulo, tipo, enviada_por, min(created_at) as em, count(*) as total, sum(case when whatsapp_em is not null then 1 else 0 end) as por_whatsapp, sum(case when email_em is not null then 1 else 0 end) as por_email')
                ->whereNotNull('enviada_por')->groupBy('titulo', 'tipo', 'enviada_por')->orderByDesc('em')->limit(30)->get(),
            'totais' => [
                'ativos' => $this->avisos->destinatarios('todos')->count(),
                'whatsapp' => $this->avisos->destinatarios('todos')->where('aviso_whatsapp', true)->count(),
                'email' => $this->avisos->destinatarios('todos')->where('aviso_email', true)->count(),
                'divulgacoes' => $this->avisos->destinatarios('todos')->where('aviso_divulgacoes', true)->count(),
            ],
        ]);
    }

    public function enviar(Request $r)
    {
        $d = $r->validate([
            'titulo' => ['required', 'string', 'max:250'],
            'mensagem' => ['required', 'string', 'max:3000'],
            'tipo' => ['required', Rule::in(array_keys(Notificacao::TIPOS))],
            'alcance' => ['required', Rule::in(['todos', 'regional', 'um'])],
            'regional_id' => ['nullable', 'required_if:alcance,regional', 'integer', 'exists:regionais,id'],
            'associado_id' => ['nullable', 'required_if:alcance,um', 'integer', 'exists:associados,id'],
            'link' => ['nullable', 'url', 'max:500'],
        ]);
        try {
            $total = $this->avisos->enviar($r->user(), $d);
        } catch (DomainException $e) {
            abort(403, $e->getMessage());
        }

        return back()->with('success', "Aviso enviado para {$total} associado(s). Ele aparece na área de cada um; WhatsApp e e-mail saem aos poucos, só para quem deixou marcado.");
    }
}
