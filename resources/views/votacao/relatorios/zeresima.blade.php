@extends('votacao.relatorios.layout', ['dataDoc' => $p->zeresima_em])
@section('title', 'Zerésima – ' . $p->titulo)
@section('content')
<h2>Zerésima</h2>
<p style="text-align:justify">Certifica-se que, em {{ $p->zeresima_em->format('d/m/Y \à\s H:i:s') }}, antes da abertura da votação marcada para
    {{ $p->inicio->format('d/m/Y \à\s H:i') }} (encerramento em {{ $p->fim->format('d/m/Y \à\s H:i') }}), não havia nenhum voto registrado
    para as opções abaixo, e que a cédula e a folha de votação foram travadas, não podendo mais ser alteradas.</p>
@foreach ($p->cedulas as $c)
    <table>
        <tr><th>{{ $c->titulo }}{{ $c->regional ? ' – Regional ' . $c->regional->nome : '' }}</th><th>Votos</th></tr>
        @foreach ($c->opcoes as $o)<tr><td>{{ $o->numero ? $o->numero . ' – ' : '' }}{{ $o->nome }}</td><td class="n">0</td></tr>@endforeach
        @if ($p->permite_branco)<tr><td>{{ $p->porPergunta() ? 'Abstenção' : 'Voto em Branco' }}</td><td class="n">0</td></tr>@endif
        @if ($p->permite_nulo && !$p->porPergunta())<tr><td>Voto Nulo</td><td class="n">0</td></tr>@endif
    </table>
    <div class="nota">Eleitores aptos nesta cédula: {{ $p->eleitores()->where('cedula_id', $c->id)->count() }}</div>
@endforeach
<div class="nota">Código de conferência da configuração: {{ $p->zeresima_hash }}<br>
    (na apuração, o sistema confere este código; se algo tiver mudado depois da zerésima, a apuração é bloqueada)</div>
@endsection
