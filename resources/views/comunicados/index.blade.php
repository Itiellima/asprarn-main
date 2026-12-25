@extends('layouts.main')

@section('title', 'ASPRA-RN - Comunicados')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 900px">
        <h3 class="mb-1"><i class="bi bi-megaphone"></i> Comunicados da ASPRA</h3>
        <p class="text-muted small">Editais, convocações, cartas e comunicados enviados a você. Quando pedirmos, clique em "Dar ciência" depois de ler.</p>

        <div class="list-group shadow-sm">
            @forelse ($itens as $d)
                <a href="{{ route('comunicados.show', $d) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2 {{ $d->visualizado_em ? '' : 'fw-semibold' }}">
                    <span>{{ $d->publicacao->titulo }}<span class="d-block small text-muted fw-normal">{{ $d->publicacao->publicado_em->format('d/m/Y') }}</span></span>
                    @if ($d->ciente_em)
                        <span class="badge bg-success">ciência dada</span>
                    @elseif ($d->publicacao->exige_ciencia)
                        <span class="badge bg-warning text-dark">dar ciência</span>
                    @elseif (!$d->visualizado_em)
                        <span class="badge bg-primary">novo</span>
                    @endif
                </a>
            @empty
                <div class="list-group-item text-muted">Nenhum comunicado por enquanto.</div>
            @endforelse
        </div>
        <div class="mt-3">{{ $itens->links('pagination::bootstrap-5') }}</div>
    </div>
@endsection
