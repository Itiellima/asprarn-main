@extends('contador._layout')
@section('contador')
    <div class="row g-2 mb-3">
        @foreach (\App\Models\Cobranca::STATUS as $k => $r)
            <div class="col"><div class="card card-body py-2 small"><div class="text-muted">{{ $r }} (vencimento no período)</div><div class="fw-semibold">{{ $totais[$k]->n ?? 0 }} · R$ {{ number_format(($k === 'paga' ? ($totais[$k]->pago ?? 0) : ($totais[$k]->total ?? 0)), 2, ',', '.') }}</div></div></div>
        @endforeach
    </div>
    <table class="table table-sm small"><thead class="table-light"><tr><th>Nº</th><th>Tipo</th><th>Associado</th><th>Vencimento</th><th>Situação</th><th>Pago em</th><th class="text-end">Valor</th></tr></thead><tbody>
        @foreach ($cobrancas as $c)
            <tr><td>{{ $c->numero }}</td><td>{{ $c->tipo?->nome }}</td><td>{{ $cfg->mostrar_nomes ? $c->associado?->nome : '(associado)' }}</td><td>{{ $c->vencimento->format('d/m/Y') }}</td><td>{{ $c->situacao() }}</td><td>{{ $c->pago_em?->format('d/m/Y') }}</td><td class="text-end">{{ number_format($c->valor_pago ?? $c->valor, 2, ',', '.') }}</td></tr>
        @endforeach
    </tbody></table>
    {{ $cobrancas->links() }}
@endsection
