@extends('layouts.main')

@section('title', 'ASPRA-RN - Minhas assinaturas')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <h3 class="mb-1">Minhas assinaturas</h3>
        <p class="text-muted small">Documentos que estão esperando a sua assinatura pelo gov.br. Os pedidos da RUK chegam por e-mail ou WhatsApp.</p>

        <div class="card shadow-sm">
            <ul class="list-group list-group-flush">
                @forelse ($pendentes as $s)
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <strong>{{ $s->documento->titulo }}</strong>
                            <div class="small text-muted">Você assina como {{ $s->papelDescricao() }} · enviado em {{ $s->documento->enviado_em?->format('d/m/Y') }}</div>
                        </div>
                        <a href="{{ route('assinaturas.show', $s->documento) }}" class="btn btn-sm btn-primary">Assinar</a>
                    </li>
                @empty
                    <li class="list-group-item text-muted text-center py-4">Nada esperando a sua assinatura.</li>
                @endforelse
            </ul>
        </div>
    </div>
@endsection
