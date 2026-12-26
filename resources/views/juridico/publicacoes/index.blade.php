@extends('layouts.main')
@section('title', 'Jurídico informa – Jurídico ASPRA-RN')
@section('content')
@include('juridico._nav')
<div class="container">
    <h4 class="mb-1"><i class="bi bi-megaphone"></i> Jurídico informa</h4>
    <p class="text-muted small">Vídeos, avisos, divulgação dos trabalhos do setor e orientações aos associados.
        @if ($publica) Como coordenação, você publica direto ou aprova o que a equipe enviar. @else A equipe escreve e envia; o(a) Coordenador(a) Jurídico(a) aprova e publica. @endif
        As publicações aparecem na Minha Página dos associados; marcadas como abertas, também no <a href="{{ route('juridico-informa.publico') }}" target="_blank">site</a>.</p>

    @php $p = $editar ?? new \App\Models\Juridico\Publicacao(['tipo' => 'orientacao']); @endphp
    <form method="POST" action="{{ $p->exists ? route('juridico.publicacoes.update', $p) : route('juridico.publicacoes.store') }}" class="card shadow-sm mb-4" id="form-publicacao">@csrf @if ($p->exists) @method('PUT') @endif
        <div class="card-header text-white fw-semibold" style="background:#0a499c">{{ $p->exists ? 'Editar publicação' : 'Nova publicação' }}</div>
        <div class="card-body row g-2">
            @if ($p->status === 'recusada' && $p->motivo)<div class="col-12"><div class="alert alert-warning small mb-1"><b>Devolvida para ajuste:</b> {{ $p->motivo }}</div></div>@endif
            <div class="col-md-3"><label class="form-label small">Tipo</label>
                <select name="tipo" class="form-select form-select-sm">@foreach (\App\Models\Juridico\Publicacao::TIPOS as $k => [$nome])<option value="{{ $k }}" @selected(old('tipo', $p->tipo) === $k)>{{ $nome }}</option>@endforeach</select></div>
            <div class="col-md-9"><label class="form-label small">Título</label><input name="titulo" class="form-control form-control-sm" required maxlength="200" value="{{ old('titulo', $p->titulo) }}" placeholder="Ex.: Como pedir a revisão da sua promoção"></div>
            <div class="col-12"><label class="form-label small">Texto</label><textarea name="texto" rows="6" class="form-control form-control-sm" maxlength="10000" placeholder="Explique de forma simples. Não coloque dados pessoais de associados.">{{ old('texto', $p->texto) }}</textarea></div>
            <div class="col-md-6"><label class="form-label small">Link do vídeo (YouTube ou outra plataforma)</label><input name="link_video" type="url" class="form-control form-control-sm" value="{{ old('link_video', $p->link_video) }}" placeholder="https://youtube.com/watch?v=..."></div>
            <div class="col-md-6"><label class="form-label small">Link de apoio (opcional)</label><input name="link" type="url" class="form-control form-control-sm" value="{{ old('link', $p->link) }}" placeholder="Cartilha, notícia, decisão..."></div>
            <div class="col-12 d-flex flex-wrap gap-3 small">
                <label><input type="checkbox" name="aberta" value="1" @checked(old('aberta', $p->aberta))> Mostrar também no site público</label>
                @if ($publica)<label><input type="checkbox" name="fixada" value="1" @checked(old('fixada', $p->fixada))> Fixar no alto</label>
                    <label><input type="checkbox" name="avisar" value="1"> Ao publicar, avisar os associados (WhatsApp, e-mail ou app, conforme a preferência de cada um)</label>@endif
            </div>
        </div>
        <div class="card-footer d-flex flex-wrap gap-2 justify-content-end">
            @if ($p->exists)<a href="{{ route('juridico.publicacoes.index') }}" class="btn btn-sm btn-outline-secondary me-auto">Cancelar edição</a>@endif
            <button name="depois" value="salvar" class="btn btn-sm btn-outline-primary">Salvar rascunho</button>
            @if ($publica)
                <button name="depois" value="publicar" class="btn btn-sm btn-success"><i class="bi bi-send-check"></i> Publicar</button>
            @else
                <button name="depois" value="enviar" class="btn btn-sm btn-primary"><i class="bi bi-send"></i> Enviar ao Coordenador</button>
            @endif
        </div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>Publicação</th><th>Situação</th><th>Autor</th><th style="width:24rem"></th></tr></thead>
            <tbody>
            @forelse ($lista as $item)
                @php [$tn, $ti, $tc] = \App\Models\Juridico\Publicacao::TIPOS[$item->tipo]; [$sn, $sc] = \App\Models\Juridico\Publicacao::STATUS[$item->status]; @endphp
                <tr>
                    <td><span class="badge text-bg-{{ $tc }}"><i class="bi {{ $ti }}"></i> {{ $tn }}</span> <b>{{ $item->titulo }}</b>
                        <div class="small text-muted">@if ($item->aberta)<i class="bi bi-globe"></i> também no site · @endif @if ($item->fixada)<i class="bi bi-pin"></i> fixada · @endif
                            @if ($item->publicada_em)publicada {{ $item->publicada_em->format('d/m/Y H:i') }}@else atualizada {{ $item->updated_at->format('d/m/Y H:i') }}@endif
                            @if ($item->avisados) · {{ $item->avisados }} avisado(s)@endif</div></td>
                    <td><span class="badge text-bg-{{ $sc }}">{{ $sn }}</span>@if ($item->motivo && in_array($item->status, ['recusada', 'arquivada']))<div class="small text-muted">{{ $item->motivo }}</div>@endif</td>
                    <td class="small">{{ $item->autor?->name }}@if ($item->aprovador)<div class="text-muted">aprovada por {{ $item->aprovador->name }}</div>@endif</td>
                    <td class="small">
                        <div class="d-flex flex-wrap gap-1">
                            @if (app(\App\Services\Juridico\PublicacaoService::class)->podeEditar(auth()->user(), $item))<a href="{{ route('juridico.publicacoes.index', ['editar' => $item->id]) }}#form-publicacao" class="btn btn-sm btn-outline-secondary py-0">Editar</a>@endif
                            @if (!$publica && $item->autor_id === auth()->id() && in_array($item->status, ['rascunho', 'recusada']))
                                <form method="POST" action="{{ route('juridico.publicacoes.decidir', $item) }}">@csrf<input type="hidden" name="acao" value="enviar"><button class="btn btn-sm btn-primary py-0">Enviar ao Coordenador</button></form>
                            @endif
                            @if ($publica && in_array($item->status, ['rascunho', 'aguardando', 'recusada', 'arquivada']))
                                <form method="POST" action="{{ route('juridico.publicacoes.decidir', $item) }}" class="d-flex gap-1 align-items-center">@csrf<input type="hidden" name="acao" value="publicar">
                                    @unless ($item->avisados_em)<label class="text-nowrap"><input type="checkbox" name="avisar" value="1"> avisar</label>@endunless
                                    <button class="btn btn-sm btn-success py-0">Publicar</button></form>
                            @endif
                            @if ($publica && $item->status === 'aguardando')
                                <details><summary class="btn btn-sm btn-outline-danger py-0">Devolver</summary>
                                    <form method="POST" action="{{ route('juridico.publicacoes.decidir', $item) }}" class="mt-1">@csrf<input type="hidden" name="acao" value="devolver">
                                        <input name="motivo" class="form-control form-control-sm mb-1" placeholder="O que ajustar" required minlength="5"><button class="btn btn-sm btn-danger py-0">Devolver</button></form></details>
                            @endif
                            @if ($item->status === 'publicada')
                                <a href="{{ route('minha-area.juridico-informa.show', $item) }}" class="btn btn-sm btn-outline-primary py-0" target="_blank">Ver</a>
                                @if ($publica)
                                    <details><summary class="btn btn-sm btn-outline-dark py-0">Retirar do ar</summary>
                                        <form method="POST" action="{{ route('juridico.publicacoes.decidir', $item) }}" class="mt-1">@csrf<input type="hidden" name="acao" value="retirar">
                                            <input name="motivo" class="form-control form-control-sm mb-1" placeholder="Motivo" required minlength="5"><button class="btn btn-sm btn-dark py-0">Retirar</button></form></details>
                                @endif
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-muted text-center py-3">Nenhuma publicação ainda.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
</div>
@endsection
