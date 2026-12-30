@extends('layouts.main')

@section('title', 'Planos dos associados')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-3">
        <a href="{{ route('planos.index') }}" class="small">&larr; Planos</a>
        <h3 class="mt-1">Planos dos associados</h3>

        <form method="GET" action="{{ route('planos.associados.index') }}" class="row g-2 mb-3">
            <div class="col"><input type="search" name="busca" value="{{ $busca }}" class="form-control" aria-label="Buscar associado" placeholder="Nome, matrícula ou CPF completo"></div>
            <div class="col-auto"><button class="btn btn-primary">Buscar</button></div>
        </form>

        @if ($associados->isEmpty())
            <div class="alert alert-light border">Nenhum associado encontrado.</div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead><tr><th>Associado</th><th>Matrícula</th><th>Plano em vigor</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($associados as $a)
                            <tr>
                                <td>{{ $a->nome }}</td>
                                <td>{{ $a->matricula ?: '—' }}</td>
                                <td>@if (isset($planos[$a->id])){{ $planos[$a->id] }}@else<span class="text-muted">nenhum</span>@endif</td>
                                <td class="text-end"><a href="{{ route('planos.associados.show', $a->id) }}" class="btn btn-sm btn-primary">{{ isset($planos[$a->id]) ? 'Ver ou trocar' : 'Vincular plano' }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $associados->links('pagination::bootstrap-5') }}
        @endif
    </div>
@endsection
