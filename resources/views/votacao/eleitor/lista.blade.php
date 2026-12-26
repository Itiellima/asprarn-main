@extends('votacao.eleitor.layout')
@section('content')
<div class="trilha text-end mb-2">Você está em: @auth<a href="{{ route('dashboard') }}">Página Inicial</a> › @endauth Votação</div>
<table class="table table-bordered cedula">
    <thead><tr><th>Votação</th><th style="width:28%">Período</th><th style="width:22%">Ação</th></tr></thead>
    <tbody>
    @forelse ($eleitores as $e)
        @php $p = $e->pleito; $sit = $p->situacao(); @endphp
        <tr>
            <td><div class="fw-bold">{{ $p->titulo }}</div><div class="small text-muted">{{ $p->tipoDescricao() }}{{ $e->cedula?->regional ? ' · Regional ' . $e->cedula->regional->nome : '' }}</div></td>
            <td class="small">De {{ $p->inicio->format('d/m/Y H:i') }}<br>até {{ $p->fim->format('d/m/Y H:i') }}</td>
            <td class="text-center">
                @if ($e->votou_em)
                    <span class="text-success fw-bold"><i class="bi bi-check-circle"></i> Você já votou</span>
                    <div><a class="small" href="{{ route('votacao.comprovante', $p) }}">Ver comprovante</a></div>
                    @if ($p->apurado_em)<a class="small" href="{{ route('votacao.resultado', $p) }}">Ver resultado</a>@endif
                @elseif ($sit === 'aberta')
                    <a href="{{ route('votacao.cedula', $p) }}" class="btn btn-votar">VOTAR</a>
                @elseif ($sit === 'aguardando')
                    <span class="text-muted">Abre em {{ $p->inicio->format('d/m/Y \à\s H:i') }}</span>
                @elseif ($sit === 'apurada')
                    <span class="text-muted">Encerrada</span><div><a class="small" href="{{ route('votacao.resultado', $p) }}">Ver resultado</a></div>
                @else
                    <span class="text-muted">Encerrada</span>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="3" class="text-center text-muted">Nenhuma votação liberada para você. Se você acha que deveria votar, procure a Comissão Eleitoral.</td></tr>
    @endforelse
    </tbody>
</table>
@guest<a href="{{ route('votacao.entrar') }}" class="small">Tenho código de outra votação</a>@endguest
@endsection
