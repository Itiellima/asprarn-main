<?php

namespace App\Http\Controllers\Juridico;

use App\Http\Controllers\Controller;
use App\Models\Juridico\Publicacao;
use App\Services\Juridico\PublicacaoService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "Jurídico informa": vídeos, avisos, divulgações dos trabalhos e orientações aos associados */
class PublicacaoController extends Controller
{
    public function __construct(private PublicacaoService $servico)
    {
    }

    // ---------------------------------------------------------------- equipe jurídica

    public function index(Request $r)
    {
        $u = $r->user();
        abort_unless($this->servico->escreve($u), 403);
        $editar = $r->filled('editar') ? Publicacao::find($r->integer('editar')) : null;
        if ($editar && !$this->servico->podeEditar($u, $editar)) {
            $editar = null;
        }

        return view('juridico.publicacoes.index', [
            'lista' => Publicacao::with(['autor:id,name', 'aprovador:id,name'])
                ->when(!$this->servico->publica($u), fn ($q) => $q->where(fn ($q) => $q->where('autor_id', $u->id)->orWhere('status', 'publicada')))
                ->orderByRaw("CASE status WHEN 'aguardando' THEN 0 WHEN 'rascunho' THEN 1 WHEN 'recusada' THEN 2 WHEN 'publicada' THEN 3 ELSE 4 END")
                ->orderByDesc('updated_at')->limit(100)->get(),
            'publica' => $this->servico->publica($u),
            'editar' => $editar,
        ]);
    }

    public function salvar(Request $r, ?Publicacao $publicacao = null)
    {
        $d = $r->validate([
            'tipo' => ['required', Rule::in(array_keys(Publicacao::TIPOS))],
            'titulo' => 'required|string|max:200',
            'texto' => 'nullable|string|max:10000',
            'link_video' => ['nullable', 'url', 'max:500', 'required_if:tipo,video'],
            'link' => 'nullable|url|max:500',
            'aberta' => 'nullable|boolean',
            'fixada' => 'nullable|boolean',
        ], ['link_video.required_if' => 'Publicação de vídeo precisa do link do vídeo (YouTube ou outra plataforma).']);

        try {
            $p = $this->servico->salvar($r->user(), $d, $publicacao?->exists ? $publicacao : null);
            if ($r->input('depois') === 'enviar') {
                $this->servico->enviar($r->user(), $p);

                return redirect()->route('juridico.publicacoes.index')->with('success', 'Enviada ao Coordenador Jurídico para aprovação.');
            }
            if ($r->input('depois') === 'publicar') {
                $n = $this->servico->decidir($r->user(), $p, 'publicar', null, $r->boolean('avisar'));

                return redirect()->route('juridico.publicacoes.index')->with('success', 'Publicada.' . ($n ? " Aviso enviado a {$n} associado(s)." : ''));
            }
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('juridico.publicacoes.index')->with('success', 'Rascunho salvo.');
    }

    public function decidir(Request $r, Publicacao $publicacao)
    {
        $d = $r->validate(['acao' => 'required|in:publicar,devolver,retirar,enviar', 'motivo' => 'nullable|required_if:acao,devolver|required_if:acao,retirar|string|min:5|max:1000'],
            ['motivo.required_if' => 'Escreva o motivo.']);
        try {
            if ($d['acao'] === 'enviar') {
                $this->servico->enviar($r->user(), $publicacao);

                return back()->with('success', 'Enviada ao Coordenador Jurídico para aprovação.');
            }
            $n = $this->servico->decidir($r->user(), $publicacao, $d['acao'], $d['motivo'] ?? null, $r->boolean('avisar'));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', ['publicar' => 'Publicada.' . ($n ? " Aviso enviado a {$n} associado(s)." : ''), 'devolver' => 'Devolvida ao autor para ajuste.', 'retirar' => 'Retirada do ar.'][$d['acao']]);
    }

    // ---------------------------------------------------------------- associado e site

    public function lista(Request $r)
    {
        return view('juridico.publicacoes.lista', ['lista' => Publicacao::publicadas()->when($r->filled('tipo'), fn ($q) => $q->where('tipo', $r->input('tipo')))->paginate(12)->withQueryString(), 'publica' => false]);
    }

    public function mostrar(Publicacao $publicacao)
    {
        abort_unless($publicacao->status === 'publicada', 404);

        return view('juridico.publicacoes.mostrar', ['p' => $publicacao, 'publica' => false]);
    }

    public function listaPublica(Request $r)
    {
        return view('juridico.publicacoes.lista', ['lista' => Publicacao::publicadas()->where('aberta', true)->when($r->filled('tipo'), fn ($q) => $q->where('tipo', $r->input('tipo')))->paginate(12)->withQueryString(), 'publica' => true]);
    }

    public function mostrarPublica(Publicacao $publicacao)
    {
        abort_unless($publicacao->status === 'publicada' && $publicacao->aberta, 404);

        return view('juridico.publicacoes.mostrar', ['p' => $publicacao, 'publica' => true]);
    }
}
