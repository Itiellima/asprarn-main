@extends('votacao.relatorios.layout', ['dataDoc' => $p->apurado_em])
@section('title', 'Resultado – ' . $p->titulo)
@section('content')
@php $r = $p->resultado; $porPergunta = $p->porPergunta(); @endphp
@foreach ($r['cedulas'] as $c)
    <h2>Resultado Final{{ count($r['cedulas']) > 1 ? ' – ' . ($c['regional'] ? 'Regional ' . $c['regional'] : $c['titulo']) : '' }}</h2>
    @if ($porPergunta)<div style="text-align:center;margin-bottom:6px">{{ $c['titulo'] }}</div>@endif
    <table>
        <tr><th>{{ $porPergunta ? 'Resposta' : 'Candidato' }}</th><th>Total de Votos</th></tr>
        @foreach ($c['linhas'] as $l)
            <tr>
                <td>
                    @if ($porPergunta)<strong>{{ $l['nome'] }}</strong>
                    @else
                        <strong>Nome:</strong> {{ $l['numero'] ? $l['numero'] . ' – ' : '' }}{{ $l['nome'] }}
                        @if ($l['detalhes'])<br><span style="font-size:13px;white-space:pre-line">{{ $l['detalhes'] }}</span>@endif
                    @endif
                </td>
                <td class="n">{{ $l['votos'] }}</td>
            </tr>
        @endforeach
        @if ($p->permite_branco)<tr><td>{{ $porPergunta ? 'Abstenção' : 'Voto em Branco' }}</td><td class="n">{{ $c['branco'] }}</td></tr>@endif
        @if ($p->permite_nulo && !$porPergunta)<tr><td>Voto Nulo</td><td class="n">{{ $c['nulo'] }}</td></tr>@endif
    </table>
    <div class="total">Total Geral de Votos: {{ $c['total'] }}</div>
    <div class="nota">
        Eleitores aptos: {{ $c['aptos'] }} · Compareceram: {{ $c['total'] }} ({{ $c['aptos'] ? number_format($c['total'] / $c['aptos'] * 100, 1, ',', '.') : 0 }}%).
        @if ($c['vencedor'])
            <strong>{{ $porPergunta ? 'Resultado: ' . ($c['vencedor']['nome'] === 'Sim' ? 'APROVADO' : 'REJEITADO') : 'Eleito(a): ' . $c['vencedor']['nome'] }}</strong>.
        @endif
        {{ $c['criterio'] }}
    </div>
@endforeach
@if (empty($paraEleitor) && $nominais->isNotEmpty())
    <h2>Votos nominais (votação aberta)</h2>
    <table><tr><th>Membro</th><th>Voto</th></tr>
        @foreach ($nominais as $n)<tr><td>{{ $n->nome }}</td><td>{{ $n->opcao ?? ($n->especial === 'branco' ? 'Abstenção' : 'Nulo') }}</td></tr>@endforeach
    </table>
@endif
<div class="nota">Votação de {{ $p->inicio->format('d/m/Y H:i') }} a {{ $p->fim->format('d/m/Y H:i') }}. Apurada em {{ $p->apurado_em->format('d/m/Y \à\s H:i') }}. Zerésima emitida em {{ $p->zeresima_em->format('d/m/Y \à\s H:i') }}.</div>
@endsection
