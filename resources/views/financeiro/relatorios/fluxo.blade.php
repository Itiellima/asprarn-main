@extends('financeiro.components.layout')

@section('financeiro-content-header')
    Fluxo de caixa {{ $ano }}
@endsection

@section('financeiro-content')
    @php
        $real = fn ($v) => number_format((float) $v, 2, ',', '.');
        $rotulos = $meses->map(fn ($m) => mb_substr($m['nome'], 0, 3))->values();
    @endphp

    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
        <a href="{{ route('financeiro.relatorios.fluxo', ['ano' => $ano - 1]) }}" class="btn btn-sm btn-outline-primary">&laquo; {{ $ano - 1 }}</a>
        <strong class="mx-2">{{ $ano }}</strong>
        @if ($ano < now()->year + 1)
            <a href="{{ route('financeiro.relatorios.fluxo', ['ano' => $ano + 1]) }}" class="btn btn-sm btn-outline-primary">{{ $ano + 1 }} &raquo;</a>
        @endif
        <span class="small text-muted ms-2">Realizado = pago/recebido. Previsto = tudo o que foi lançado para o mês (pelo vencimento), exceto cancelados.</span>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body"><canvas id="graficoFluxo" height="90"></canvas></div>
    </div>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Mês</th>
                        <th class="text-end">Receita realizada</th>
                        <th class="text-end">Receita prevista</th>
                        <th class="text-end">Despesa realizada</th>
                        <th class="text-end">Despesa prevista</th>
                        <th class="text-end">Saldo do mês</th>
                        <th class="text-end">Acumulado realizado</th>
                        <th class="text-end">Acumulado previsto</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($meses as $m)
                        <tr>
                            <td>{{ $m['nome'] }}</td>
                            <td class="text-end text-success">{{ $real($m['receita_realizada']) }}</td>
                            <td class="text-end text-muted">{{ $real($m['receita_prevista']) }}</td>
                            <td class="text-end text-danger">{{ $real($m['despesa_realizada']) }}</td>
                            <td class="text-end text-muted">{{ $real($m['despesa_prevista']) }}</td>
                            <td class="text-end fw-semibold {{ $m['saldo_realizado'] < 0 ? 'text-danger' : '' }}">{{ $real($m['saldo_realizado']) }}</td>
                            <td class="text-end">{{ $real($m['acumulado_realizado']) }}</td>
                            <td class="text-end text-muted">{{ $real($m['acumulado_previsto']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="table-light">
                    <tr>
                        <th>Ano</th>
                        <th class="text-end">{{ $real($meses->sum('receita_realizada')) }}</th>
                        <th class="text-end">{{ $real($meses->sum('receita_prevista')) }}</th>
                        <th class="text-end">{{ $real($meses->sum('despesa_realizada')) }}</th>
                        <th class="text-end">{{ $real($meses->sum('despesa_prevista')) }}</th>
                        <th class="text-end">{{ $real($meses->sum('saldo_realizado')) }}</th>
                        <th colspan="2"></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof Chart === 'undefined') return;
            new Chart(document.getElementById('graficoFluxo'), {
                data: {
                    labels: @json($rotulos),
                    datasets: [
                        { type: 'bar', label: 'Receitas', data: @json($meses->pluck('receita_realizada')), backgroundColor: '#198754' },
                        { type: 'bar', label: 'Despesas', data: @json($meses->pluck('despesa_realizada')), backgroundColor: '#dc3545' },
                        { type: 'line', label: 'Saldo acumulado', data: @json($meses->pluck('acumulado_realizado')), borderColor: '#0d6efd', yAxisID: 'y1', tension: 0.2 },
                    ],
                },
                options: { interaction: { mode: 'index', intersect: false }, scales: { y: { beginAtZero: true }, y1: { position: 'right', grid: { drawOnChartArea: false } } } },
            });
        });
    </script>
@endsection
