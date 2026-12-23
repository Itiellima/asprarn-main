@extends('votacao.eleitor.layout')
@section('content')
@php $porPergunta = $p->porPergunta(); @endphp
<div class="trilha text-end mb-2">Você está em: @auth<a href="{{ route('dashboard') }}">Página Inicial</a> › @endauth<a href="{{ route('votacao.lista') }}">Votação</a> › Votar</div>
@if ($p->descricao)<div class="mb-3" style="white-space:pre-line">{{ $p->descricao }}</div>@endif
@if ($porPergunta)<h5 class="fw-bold mb-3">{{ $cedula->titulo }}</h5>@endif
<table class="table table-bordered table-striped cedula">
    <thead><tr><th style="width:120px">{{ $porPergunta ? 'Resposta' : 'Foto' }}</th><th>{{ $porPergunta ? 'Opção' : 'Pleito: ' . $p->titulo }}</th><th style="width:140px">Ação</th></tr></thead>
    <tbody>
    @php
        $linhas = collect();
        if ($p->permite_branco) $linhas->push(['branco', null]);
        if ($p->permite_nulo && !$porPergunta) $linhas->push(['nulo', null]);
        foreach ($cedula->opcoes as $o) $linhas->push(['opcao', $o]);
        if ($porPergunta) $linhas = $linhas->sortBy(fn ($l) => $l[0] === 'branco' ? 1 : 0)->values();
    @endphp
    @foreach ($linhas as [$tipo, $opcao])
        <tr>
            @include('votacao.eleitor._opcao', ['tipo' => $tipo, 'opcao' => $opcao, 'porPergunta' => $porPergunta])
            <td class="text-center">
                <form method="POST" action="{{ route('votacao.confirmar', $p) }}">@csrf
                    <input type="hidden" name="escolha" value="{{ $opcao?->id ?? $tipo }}">
                    <button class="btn btn-votar">VOTAR</button>
                </form>
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
@endsection
