@extends('layouts.main')

@section('title', 'ASPRA-RN - Guia ' . $g->codigo)

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4" style="max-width: 640px">
        <a href="{{ route('minha-area.convenios') }}" class="small">← Convênios</a>
        <div class="card shadow mt-2 text-center border-{{ $g->valida() ? 'success' : 'secondary' }}">
            <div class="card-header bg-primary text-white"><img src="/img/logo.png" alt="" style="height: 28px" onerror="this.remove()"> <strong>ASPRA PM/RN – Guia de convênio</strong></div>
            <div class="card-body">
                <div class="small text-muted">Código da guia</div>
                <div class="display-5 fw-bold font-monospace">{{ $g->codigo }}</div>
                <span class="badge fs-6 bg-{{ $g->valida() ? 'success' : ($g->status === 'pendente' ? 'warning text-dark' : 'secondary') }}">{{ $g->situacao() }}</span>
                <hr>
                <div class="fs-5">{{ $g->servico?->nome }}</div>
                <div>{{ $g->empresa?->nome }}@if ($g->empresa?->registroProfissional()) <span class="small text-muted">· {{ $g->empresa->registroProfissional() }}</span>@endif</div>
                <div class="mt-2">Para: <strong>{{ $g->beneficiario }}</strong>{{ $g->parentesco ? ' (' . $g->parentesco . ')' : ' (titular)' }}</div>
                @if ($g->validade)<div>Válida até <strong>{{ $g->validade->format('d/m/Y') }}</strong></div>@endif
                @if ($g->valor !== null)<div>Valor a pagar na empresa: R$ {{ number_format($g->valor, 2, ',', '.') }}</div>@endif
                @if ($g->status === 'negada' && $g->motivo)<div class="alert alert-warning mt-2 small">{{ $g->motivo }}</div>@endif
                @if ($g->status === 'realizada')<div class="text-success mt-2">Atendimento feito em {{ $g->realizada_em?->format('d/m/Y') }}.</div>@endif
            </div>
            <div class="card-footer small text-muted">Mostre esta tela na empresa conveniada. <button class="btn btn-sm btn-outline-secondary ms-1" onclick="window.print()">Imprimir</button></div>
        </div>
    </div>
@endsection
