<?php

namespace App\Http\Controllers\Protocolo;

use App\Http\Controllers\Controller;
use App\Models\ProtocoloPublicacao;
use App\Models\ProtocoloPublicacaoDestinatario;
use App\Services\Protocolo\FerramentasService;
use Illuminate\Http\Request;

/** Publicações do Protocolo vistas pelo associado (com "Dar ciência") e, quando marcado, no site */
class ComunicadosController extends Controller
{
    public function __construct(private FerramentasService $ferramentas)
    {
    }

    public function index(Request $request)
    {
        $associadoId = (int) $request->user()->associado_id;
        abort_unless($associadoId, 403);

        return view('comunicados.index', ['itens' => $this->ferramentas->doAssociado($associadoId)->paginate(20)]);
    }

    public function show(Request $request, ProtocoloPublicacaoDestinatario $destinatario)
    {
        $this->exigirDono($request, $destinatario);
        abort_if($destinatario->publicacao->retirada_em, 404);
        $this->ferramentas->registrarVisualizacao($destinatario);

        return view('comunicados.show', ['d' => $destinatario->load('publicacao.documento.assinaturas')]);
    }

    public function ciencia(Request $request, ProtocoloPublicacaoDestinatario $destinatario)
    {
        $this->exigirDono($request, $destinatario);
        abort_if($destinatario->publicacao->retirada_em, 404);
        $this->ferramentas->darCienciaAssociado($destinatario, $request->ip());

        return back()->with('success', 'Ciência registrada. Obrigado!');
    }

    /** Lista pública do site: só o que foi marcado "publicar também no site" e não foi retirado */
    public function site()
    {
        return view('comunicados.site', [
            'pubs' => ProtocoloPublicacao::vigentes()->where('no_site', true)->latest('publicado_em')->paginate(20),
        ]);
    }

    public function siteShow(ProtocoloPublicacao $publicacao)
    {
        abort_unless($publicacao->no_site && !$publicacao->retirada_em, 404);

        return view('comunicados.site-show', ['pub' => $publicacao->load('documento.assinaturas')]);
    }

    private function exigirDono(Request $request, ProtocoloPublicacaoDestinatario $d): void
    {
        abort_unless((int) $d->associado_id === (int) $request->user()->associado_id, 404);
    }
}
