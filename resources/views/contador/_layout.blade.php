@extends('layouts.main')

@section('title', 'ASPRA-RN - Área do contador')

@section('content')
    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div><h3 class="mb-0">Área do contador</h3><div class="small text-muted">ASPRA PM/RN · só leitura{{ auth()->user()->acesso_expira_em ? ' · acesso até ' . auth()->user()->acesso_expira_em->format('d/m/Y') : '' }}</div></div>
            <form method="GET" class="d-flex gap-1 align-items-center small">
                <input type="date" name="de" value="{{ ($de ?? now()->subMonthNoOverflow()->startOfMonth())->toDateString() }}" class="form-control form-control-sm">
                <input type="date" name="ate" value="{{ ($ate ?? now()->subMonthNoOverflow()->endOfMonth())->toDateString() }}" class="form-control form-control-sm">
                <button class="btn btn-sm btn-primary">Ver</button>
            </form>
        </div>
        <ul class="nav nav-pills small mb-3">
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('contador.index') ? 'active' : '' }}" href="{{ route('contador.index', request()->only('de', 'ate')) }}">Início</a></li>
            @foreach (['lancamentos' => 'Contas a pagar e a receber', 'extrato' => 'Extrato', 'relatorios' => 'Relatórios', 'cobrancas' => 'Cobranças', 'folhas' => 'Folhas do governo', 'prestacoes' => 'Prestação de contas'] as $area => $nome)
                @if ($cfg->pode($area))<li class="nav-item"><a class="nav-link {{ request()->routeIs('contador.' . $area) ? 'active' : '' }}" href="{{ route('contador.' . $area, request()->only('de', 'ate')) }}">{{ $nome }}</a></li>@endif
            @endforeach
        </ul>
        @if ($cfg->pode('exportar'))
            <div class="d-flex flex-wrap gap-2 mb-3 small">
                <span class="align-self-center">Baixar o período:</span>
                @foreach (['pacote' => 'Pacote (.zip)', 'xlsx' => 'Excel', 'csv' => 'CSV', 'ofx' => 'OFX', 'pdf' => 'Relatório PDF'] as $f => $r)
                    <a class="btn btn-sm btn-outline-dark" @if ($f === 'pdf') target="_blank" @endif href="{{ route('contador.exportar', ['formato' => $f, 'de' => ($de ?? now()->subMonthNoOverflow()->startOfMonth())->toDateString(), 'ate' => ($ate ?? now()->subMonthNoOverflow()->endOfMonth())->toDateString()]) }}">{{ $r }}</a>
                @endforeach
            </div>
        @endif
        @yield('contador')
    </div>
@endsection
