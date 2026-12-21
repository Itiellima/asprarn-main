@extends('layouts.main')

@section('title', 'ASPRA-RN - Detalhe da auditoria')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    @php
        $valor = function ($v) {
            if ($v === null || $v === '') return '—';
            if (is_bool($v)) return $v ? 'Sim' : 'Não';
            if (is_array($v)) return json_encode($v, JSON_UNESCAPED_UNICODE);
            return (string) $v;
        };
    @endphp

    <div class="container py-4">
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('auditoria.index') }}" class="btn btn-link px-0 mb-2">
            <i class="bi bi-arrow-left"></i> Voltar
        </a>

        <div class="card shadow-sm mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>Registro nº {{ $auditoria->id }}</strong>
                <span class="badge bg-{{ $auditoria->eventoCor() }}">{{ $auditoria->eventoDescricao() }}</span>
            </div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-3">Data e hora</dt>
                    <dd class="col-sm-9">{{ $auditoria->created_at->format('d/m/Y \à\s H:i:s') }}</dd>

                    <dt class="col-sm-3">Usuário</dt>
                    <dd class="col-sm-9">
                        {{ $auditoria->user_nome ?? 'Sistema' }}
                        @if ($auditoria->usuario?->email) <span class="text-muted">({{ $auditoria->usuario->email }})</span> @endif
                        @if ($auditoria->regional) · {{ $auditoria->regional->nome }} @endif
                    </dd>

                    <dt class="col-sm-3">Registro</dt>
                    <dd class="col-sm-9">
                        {{ $auditoria->recurso_tipo ?? '—' }}
                        @if ($auditoria->recurso_id) nº {{ $auditoria->recurso_id }} @endif
                        @if ($auditoria->recurso_descricao) — {{ $auditoria->recurso_descricao }} @endif
                    </dd>

                    <dt class="col-sm-3">Origem</dt>
                    <dd class="col-sm-9 small">
                        IP {{ $auditoria->ip ?? '—' }}
                        @if ($auditoria->metodo) · {{ $auditoria->metodo }} @endif
                        @if ($auditoria->url) <span class="text-muted text-break">{{ $auditoria->url }}</span> @endif
                        @if ($auditoria->user_agent) <br><span class="text-muted">{{ $auditoria->user_agent }}</span> @endif
                    </dd>
                </dl>
            </div>
        </div>

        @if ($auditoria->antes || $auditoria->depois)
            <div class="card shadow-sm mb-4">
                <div class="card-header"><strong>Valores</strong></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Campo</th><th>Antes</th><th>Depois</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($auditoria->diferencas() as $campo => [$antes, $depois])
                                <tr>
                                    <td class="fw-semibold">{{ $campo }}</td>
                                    <td class="text-danger text-break">{{ $valor($antes) }}</td>
                                    <td class="text-success text-break">{{ $valor($depois) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($historico->count() > 1)
            <div class="card shadow-sm">
                <div class="card-header"><strong>Histórico deste registro</strong> <small class="text-muted">(últimos 50)</small></div>
                <ul class="list-group list-group-flush">
                    @foreach ($historico as $item)
                        <li class="list-group-item d-flex justify-content-between align-items-center {{ $item->id === $auditoria->id ? 'bg-light' : '' }}">
                            <span class="small">
                                {{ $item->created_at->format('d/m/Y H:i') }} ·
                                <span class="badge bg-{{ $item->eventoCor() }}">{{ $item->eventoDescricao() }}</span>
                                por {{ $item->user_nome ?? 'Sistema' }}
                                @if ($item->evento === 'alterado')
                                    <span class="text-muted">({{ implode(', ', array_keys($item->depois ?? [])) }})</span>
                                @endif
                            </span>
                            @if ($item->id !== $auditoria->id)
                                <a href="{{ route('auditoria.show', $item) }}" class="btn btn-sm btn-outline-secondary">Ver</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
@endsection
