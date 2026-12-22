@extends('layouts.main')

@section('title', 'ASPRA-RN - Meus protocolos')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h3 class="mb-1">Meus protocolos</h3>
                <p class="text-muted small mb-0">Faça seus pedidos à ASPRA e acompanhe cada passo.</p>
            </div>
            <a href="{{ route('meus-protocolos.create') }}" class="btn btn-primary"><i class="bi bi-plus-circle me-1"></i> Novo requerimento</a>
        </div>

        <div class="card shadow-sm">
            <ul class="list-group list-group-flush">
                @forelse ($processos as $p)
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <a href="{{ route('meus-protocolos.show', $p) }}" class="fw-semibold">{{ $p->numero }}</a> · {{ $p->assunto }}
                            <div class="small text-muted">{{ $p->tipo->nome }} · aberto em {{ $p->created_at->format('d/m/Y') }}</div>
                        </div>
                        <div class="text-end">
                            @if ($p->aguardando_interessado)<span class="badge bg-warning text-dark">a ASPRA pediu algo a você</span>@endif
                            <span class="badge bg-{{ $p->statusCor() }}">{{ $p->statusDescricao() }}</span>
                        </div>
                    </li>
                @empty
                    <li class="list-group-item text-muted text-center py-4">Você ainda não tem protocolos.</li>
                @endforelse
            </ul>
        </div>
    </div>
@endsection
