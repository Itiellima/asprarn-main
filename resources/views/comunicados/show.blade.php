@extends('layouts.main')

@section('title', 'ASPRA-RN - ' . $d->publicacao->titulo)

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 900px">
        <a href="{{ route('comunicados.index') }}" class="small"><i class="bi bi-arrow-left"></i> Comunicados</a>
        <h3 class="mt-2 mb-1">{{ $d->publicacao->titulo }}</h3>
        <div class="small text-muted mb-3">Publicado em {{ $d->publicacao->publicado_em->format('d/m/Y \à\s H:i') }}</div>

        @include('comunicados._documento', ['doc' => $d->publicacao->documento])

        <div class="mt-3">
            @if ($d->ciente_em)
                <div class="alert alert-success"><i class="bi bi-check2-circle"></i> Você deu ciência em {{ $d->ciente_em->format('d/m/Y \à\s H:i') }}.</div>
            @elseif ($d->publicacao->exige_ciencia)
                <form method="POST" action="{{ route('comunicados.ciencia', $d) }}" class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
                    @csrf
                    <span>Depois de ler, confirme que tomou conhecimento deste comunicado.</span>
                    <button class="btn btn-success"><i class="bi bi-check2-circle me-1"></i> Dar ciência</button>
                </form>
            @endif
        </div>
    </div>
@endsection
