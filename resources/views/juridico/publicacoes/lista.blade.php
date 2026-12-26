@extends('layouts.main')

@section('title', 'ASPRA-RN - Jurídico informa')

@section('content')
    @unless ($publica) @include('dashboard.layouts.nav-dashboard') @endunless
    <div class="container py-4" style="max-width: 1000px">
        @unless ($publica) @include('minha-area._topo', ['titulo' => 'Jurídico informa']) @else <h3><i class="bi bi-megaphone"></i> Jurídico informa</h3> @endunless
        <p class="text-muted">Vídeos, avisos, orientações e os trabalhos do Jurídico da ASPRA PM/RN.</p>
        <div class="d-flex flex-wrap gap-1 mb-3">
            <a href="?" class="btn btn-sm {{ request('tipo') ? 'btn-outline-primary' : 'btn-primary' }}">Tudo</a>
            @foreach (\App\Models\Juridico\Publicacao::TIPOS as $k => [$nome, $icone])
                <a href="?tipo={{ $k }}" class="btn btn-sm {{ request('tipo') === $k ? 'btn-primary' : 'btn-outline-primary' }}"><i class="bi {{ $icone }}"></i> {{ $nome }}</a>
            @endforeach
        </div>
        <div class="row g-3">
            @forelse ($lista as $p)
                @php [$tn, $ti, $tc] = \App\Models\Juridico\Publicacao::TIPOS[$p->tipo]; @endphp
                <div class="col-md-6">
                    <a href="{{ $publica ? route('juridico-informa.publico.show', $p) : route('minha-area.juridico-informa.show', $p) }}" class="card h-100 shadow-sm text-decoration-none text-reset">
                        <div class="card-body">
                            <div class="d-flex justify-content-between mb-1"><span class="badge text-bg-{{ $tc }}"><i class="bi {{ $ti }}"></i> {{ $tn }}</span>
                                <span class="small text-muted">@if ($p->fixada)<i class="bi bi-pin-angle"></i> @endif{{ $p->publicada_em->format('d/m/Y') }}</span></div>
                            <div class="fw-semibold fs-5">{{ $p->titulo }}</div>
                            <div class="small text-muted">{{ \Illuminate\Support\Str::limit(strip_tags((string) $p->texto), 160) }}</div>
                            @if ($p->link_video)<div class="small mt-1 text-danger"><i class="bi bi-play-circle"></i> Tem vídeo</div>@endif
                        </div>
                    </a>
                </div>
            @empty
                <div class="col-12"><div class="alert alert-info">Ainda não há publicações.</div></div>
            @endforelse
        </div>
        <div class="mt-3">{{ $lista->links('pagination::bootstrap-5') }}</div>
    </div>
@endsection
