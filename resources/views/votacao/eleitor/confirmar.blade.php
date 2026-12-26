@extends('votacao.eleitor.layout')
@section('content')
@php $porPergunta = $p->porPergunta(); $tipo = $opcao ? 'opcao' : $escolha; @endphp
<div class="trilha text-end mb-2">Você está em: @auth<a href="{{ route('dashboard') }}">Página Inicial</a> › @endauth<a href="{{ route('votacao.lista') }}">Votação</a> › Confirmar</div>
<h5 class="fw-bold">Confirma o seu voto?</h5>
<p class="text-muted">{{ $p->titulo }} — {{ $e->cedula->titulo }}</p>
<table class="table table-bordered cedula" style="max-width:720px">
    <tbody><tr>@include('votacao.eleitor._opcao', ['tipo' => $tipo, 'opcao' => $opcao, 'porPergunta' => $porPergunta])</tr></tbody>
</table>
<p class="small">Depois de confirmado, o voto não pode ser mudado. O voto é secreto.</p>
<div class="d-flex gap-2">
    <form method="POST" action="{{ route('votacao.votar', $p) }}">@csrf<input type="hidden" name="escolha" value="{{ $escolha }}"><button class="btn btn-votar btn-lg">CONFIRMAR</button></form>
    <a href="{{ route('votacao.cedula', $p) }}" class="btn btn-outline-secondary btn-lg">CORRIGIR</a>
</div>
@endsection
