{{-- linha da cédula: foto ou quadro de texto + dados --}}
@if ($tipo === 'branco')
    <td class="text-center"><div class="foto-texto mx-auto">{!! $porPergunta ? 'ABSTEN-<br>ÇÃO' : 'VOTO<br>BRANCO' !!}</div></td>
    <td><div class="text-muted small">{{ $porPergunta ? 'Abstenção' : 'Voto em Branco' }}</div><div>{{ $porPergunta ? 'Não quero opinar nesta questão.' : 'Não escolho nenhuma chapa.' }}</div></td>
@elseif ($tipo === 'nulo')
    <td class="text-center"><div class="foto-texto mx-auto text-danger">VOTO<br>NULO</div></td>
    <td><div class="text-muted small">Voto Nulo</div><div>Anulo o meu voto.</div></td>
@else
    <td class="text-center">
        @if ($opcao->foto)<img class="foto" src="{{ route('votacao.foto', $opcao) }}" alt="Foto">
        @else<div class="foto-texto mx-auto fw-bold {{ $porPergunta ? ($opcao->nome === 'Sim' ? 'text-success' : 'text-danger') : '' }}" style="font-size:{{ $porPergunta ? '1.6rem' : '1.4rem' }}">{{ $porPergunta ? mb_strtoupper($opcao->nome) : ($opcao->numero ?: '—') }}</div>@endif
    </td>
    <td>
        @if ($porPergunta)
            <div class="fs-5 fw-bold">{{ $opcao->nome }}</div>
        @else
            @php $chapa = $opcao->detalhes || !$opcao->associado; @endphp
            <div class="text-muted small">Dados {{ $chapa ? 'da chapa' : 'do candidato' }}:</div>
            @if ($opcao->numero)<div>Número: {{ $opcao->numero }}</div>@endif
            <div>Nome: <strong>{{ $opcao->nome }}</strong></div>
            @if (!$chapa)<div class="small">Matrícula: {{ $opcao->associado->matricula }} · {{ $opcao->associado->graduacao }}</div>@endif
            @if ($opcao->detalhes)<div class="small" style="white-space:pre-line">{{ $opcao->detalhes }}</div>@endif
        @endif
    </td>
@endif
