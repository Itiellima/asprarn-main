@extends('contador._layout')
@section('contador')
    @include('contador._resumo')
    <div class="row g-3">
        @foreach (['receitas_por_categoria' => 'Receitas por categoria', 'despesas_por_categoria' => 'Despesas por categoria'] as $k => $t)
            <div class="col-md-6"><div class="card"><div class="card-header small fw-semibold">{{ $t }}</div><table class="table table-sm small mb-0">
                @forelse (($resumo[$k] ?? []) as $cat => $v)<tr><td>{{ $cat }}</td><td class="text-end">{{ $v['qtd'] }}</td><td class="text-end">R$ {{ number_format($v['valor'], 2, ',', '.') }}</td></tr>@empty<tr><td class="text-muted">—</td></tr>@endforelse
            </table></div></div>
        @endforeach
    </div>
    <div class="card mt-3"><div class="card-header small fw-semibold">Fluxo de caixa {{ $ano }}</div><div class="table-responsive"><table class="table table-sm small mb-0">
        <thead class="table-light"><tr><th>Mês</th><th class="text-end">Receitas</th><th class="text-end">Despesas</th><th class="text-end">Saldo</th><th class="text-end">Acumulado</th></tr></thead>
        @foreach ($fluxo as $m)<tr><td>{{ $m['nome'] }}</td><td class="text-end">{{ number_format($m['receita_realizada'], 2, ',', '.') }}</td><td class="text-end">{{ number_format($m['despesa_realizada'], 2, ',', '.') }}</td><td class="text-end">{{ number_format($m['saldo_realizado'], 2, ',', '.') }}</td><td class="text-end">{{ number_format($m['acumulado_realizado'], 2, ',', '.') }}</td></tr>@endforeach
    </table></div></div>
@endsection
