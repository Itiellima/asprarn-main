@extends('layouts.main')

@section('title', 'ASPRA-RN - ' . $p->titulo)

@section('content')
    @unless ($publica) @include('dashboard.layouts.nav-dashboard') @endunless
    <div class="container py-4" style="max-width: 900px">
        @unless ($publica) @include('minha-area._topo', ['titulo' => 'Jurídico informa']) @endunless
        @php [$tn, $ti, $tc] = \App\Models\Juridico\Publicacao::TIPOS[$p->tipo]; $embed = $p->embed(); @endphp
        <span class="badge text-bg-{{ $tc }}"><i class="bi {{ $ti }}"></i> {{ $tn }}</span>
        <h3 class="mt-2 mb-1">{{ $p->titulo }}</h3>
        <div class="small text-muted mb-3">Jurídico da ASPRA PM/RN · {{ $p->publicada_em->format('d/m/Y') }}</div>
        @if ($embed)
            <div class="ratio ratio-16x9 rounded overflow-hidden shadow-sm mb-3"><iframe src="{{ $embed }}" title="{{ $p->titulo }}" allow="encrypted-media; picture-in-picture" allowfullscreen loading="lazy"></iframe></div>
        @elseif ($p->link_video)
            <a href="{{ $p->link_video }}" target="_blank" rel="noopener" class="btn btn-danger mb-3"><i class="bi bi-play-circle"></i> Assistir ao vídeo</a>
        @endif
        @if ($p->texto)<div class="card card-body shadow-sm" style="white-space: pre-line">{{ $p->texto }}</div>@endif
        @if ($p->link)<a href="{{ $p->link }}" target="_blank" rel="noopener" class="btn btn-outline-primary mt-3"><i class="bi bi-box-arrow-up-right"></i> Saiba mais</a>@endif
        <div class="alert alert-light border small mt-4 mb-0">Dúvidas sobre o seu caso? Marque um atendimento com o Jurídico pela Minha Página ou fale com a ASPRA pelo chat.</div>
        <a href="{{ $publica ? route('juridico-informa.publico') : route('minha-area.juridico-informa') }}" class="btn btn-sm btn-secondary mt-3">Voltar</a>
    </div>
@endsection
