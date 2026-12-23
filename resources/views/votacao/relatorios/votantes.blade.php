@extends('votacao.relatorios.layout', ['dataDoc' => $p->apurado_em])
@section('title', 'Lista de eleitores – ' . $p->titulo)
@section('content')
<h2>Lista de Eleitores</h2>
<table>
    <tr><th>Nome</th><th>Matrícula</th>@if ($p->tipo === 'regional')<th>Regional</th>@endif<th>Votou</th></tr>
    @foreach ($eleitores as $e)
        <tr><td>{{ $e->associado->nome }}</td><td>{{ $e->associado->matricula }}</td>@if ($p->tipo === 'regional')<td>{{ $e->cedula?->regional?->nome }}</td>@endif
            <td>{{ $e->votou_em ? 'Sim – ' . $e->votou_em->format('d/m/Y') : 'Não' }}</td></tr>
    @endforeach
</table>
<div class="total">Aptos: {{ $eleitores->count() }} · Votaram: {{ $eleitores->whereNotNull('votou_em')->count() }}</div>
@endsection
