@extends('layouts.main')

@section('title', 'ASPRA-RN - Editais e comunicados')

@section('content')
    <div class="container py-5" style="max-width: 900px">
        <h2 class="mb-1">Editais e comunicados</h2>
        <p class="text-muted">Publicações oficiais da ASPRA PM/RN.</p>
        <div class="list-group shadow-sm">
            @forelse ($pubs as $pub)
                <a href="{{ route('comunicados.site.show', $pub) }}" class="list-group-item list-group-item-action">
                    {{ $pub->titulo }}<span class="d-block small text-muted">{{ $pub->publicado_em->format('d/m/Y') }}</span></a>
            @empty
                <div class="list-group-item text-muted">Nenhuma publicação no momento.</div>
            @endforelse
        </div>
        <div class="mt-3">{{ $pubs->links('pagination::bootstrap-5') }}</div>
    </div>
@endsection
