@extends('associado.pdf.layout')

@section('titulo', 'Prestação de contas ' . $p->competenciaDescricao())

@section('conteudo')
    @php
        $real = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
        $r = $p->resumo;
        $assinaturas = $p->assinaturas->whereNull('invalidada_em');
    @endphp

    <style>
        .tabela { width: 100%; border-collapse: collapse; font-size: 10.5pt; margin-top: .5rem; }
        .tabela th, .tabela td { border: 1px solid #999; padding: 3px 6px; }
        .tabela th { background: #f1f1f1; }
        .num { text-align: right; white-space: nowrap; }
        .secao { font-weight: bold; margin-top: 1.2rem; font-size: 11.5pt; }
        .assinaturas-dig { font-size: 10pt; margin-top: 1rem; }
        .assinaturas-dig li { margin-bottom: .4rem; }
        .barra-acoes .btn-secondary { display: none; } /* "Limpar campos" não se aplica aqui */
    </style>

    <div class="titulo-documento">PRESTAÇÃO DE CONTAS – {{ mb_strtoupper($p->competenciaDescricao()) }}</div>

    <div class="conteudo compacto">
        <p>
            Situação: <strong>{{ $p->statusDescricao() }}</strong>.
            Código de conferência do documento: <strong>{{ $p->codigoVerificacao() }}</strong>.
        </p>

        <table class="tabela">
            <tr><th>Saldo no início do mês</th><td class="num">{{ $real($r['saldo_inicial']) }}</td></tr>
            <tr><th>(+) Receitas</th><td class="num">{{ $real($r['receitas']) }}</td></tr>
            <tr><th>(−) Despesas</th><td class="num">{{ $real($r['despesas']) }}</td></tr>
            <tr><th>Saldo no fim do mês</th><td class="num"><strong>{{ $real($r['saldo_final']) }}</strong></td></tr>
        </table>

        <div class="secao">Receitas por categoria</div>
        <table class="tabela">
            @forelse ($r['receitas_por_categoria'] as $categoria => $d)
                <tr><td>{{ $categoria }} ({{ $d['qtd'] }})</td><td class="num">{{ $real($d['valor']) }}</td></tr>
            @empty
                <tr><td colspan="2">Sem receitas no mês.</td></tr>
            @endforelse
        </table>

        <div class="secao">Despesas por categoria</div>
        <table class="tabela">
            @forelse ($r['despesas_por_categoria'] as $categoria => $d)
                <tr><td>{{ $categoria }} ({{ $d['qtd'] }})</td><td class="num">{{ $real($d['valor']) }}</td></tr>
            @empty
                <tr><td colspan="2">Sem despesas no mês.</td></tr>
            @endforelse
        </table>

        @if ($p->nota_tesouraria)
            <div class="secao">Nota da tesouraria</div>
            <div style="white-space: pre-line; font-size: 10.5pt">{{ $p->nota_tesouraria }}</div>
        @endif

        <div class="secao">Assinaturas eletrônicas</div>
        <ul class="assinaturas-dig">
            @forelse ($assinaturas as $a)
                <li>
                    <strong>{{ $a->nome }}</strong> – {{ $a->papelDescricao() }}{{ $a->voto ? ': ' . $a->votoDescricao() : '' }},
                    em {{ $a->assinado_em->format('d/m/Y \à\s H:i') }}. Código <strong>{{ $a->codigo }}</strong>.
                    @if ($a->parecer)<br><em>Parecer:</em> {{ $a->parecer }}@endif
                </li>
            @empty
                <li>Sem assinaturas.</li>
            @endforelse
        </ul>
        <p style="font-size: 9.5pt">
            Assinaturas registradas no sistema da ASPRA PM/RN com login e confirmação de senha de cada signatário.
            Confira cada uma em {{ url('/verificar-assinatura') }}/&lt;código&gt;.
        </p>
    </div>
@endsection
