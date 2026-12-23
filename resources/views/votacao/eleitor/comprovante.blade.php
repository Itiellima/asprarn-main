@extends('votacao.eleitor.layout')
@section('content')
<div class="trilha text-end mb-2">Você está em: @auth<a href="{{ route('dashboard') }}">Página Inicial</a> › @endauth<a href="{{ route('votacao.lista') }}">Votação</a> › Comprovante</div>
@if (session('comprovante'))<h4 class="fw-bold" style="color:#c0262d">Seu voto foi computado, obrigado!</h4>@endif
<div class="card mt-3" style="max-width:560px"><div class="card-body">
    <div class="small text-muted">Comprovante de votação</div>
    <div class="fw-bold">{{ $p->titulo }}</div>
    <div>Eleitor: {{ $e->associado->nome }}</div>
    <div>Data: {{ $e->votou_em->format('d/m/Y') }}</div>
    <div>Código do comprovante: <span class="font-monospace fw-bold">{{ $e->comprovante }}</span></div>
    <div class="small text-muted mt-2">O comprovante mostra só que você votou, não em quem.</div>
</div></div>
<button onclick="print()" class="btn btn-outline-secondary btn-sm mt-3"><i class="bi bi-printer"></i> Imprimir</button>
<a href="{{ route('votacao.lista') }}" class="btn btn-votar btn-sm mt-3">Voltar à votação</a>
@endsection
