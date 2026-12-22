@extends('layouts.main')

@section('title', 'ASPRA-RN - Transparência')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    @php
        $real = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
        $cores = ['#0d6efd', '#dc3545', '#198754', '#ffc107', '#6f42c1', '#fd7e14', '#20c997', '#6c757d', '#0dcaf0', '#d63384'];
        $coresGrafico = collect(range(0, max($despesas->count(), 1) - 1))->map(fn ($i) => $cores[$i % count($cores)])->all();
    @endphp

    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h3 class="mb-0">Transparência – contas da ASPRA</h3>
                <small class="text-muted">Para onde vai o dinheiro da associação. Mostra só os meses já aprovados pelo Conselho Fiscal.</small>
            </div>
            @if ($anos->count() > 1)
                <form method="GET">
                    <select name="ano" class="form-select" onchange="this.form.submit()">
                        @foreach ($anos as $a)
                            <option value="{{ $a }}" @selected($a === $ano)>{{ $a }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>

        @if ($meses->isEmpty())
            <div class="alert alert-info">Ainda não há meses de {{ $ano }} com a prestação de contas aprovada pelo Conselho Fiscal.</div>
        @else
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="card shadow-sm border-0 border-start border-4 border-success h-100">
                        <div class="card-body"><small class="text-muted">Entrou em {{ $ano }}</small><div class="fs-4 fw-semibold">{{ $real($totalReceitas) }}</div></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card shadow-sm border-0 border-start border-4 border-danger h-100">
                        <div class="card-body"><small class="text-muted">Saiu em {{ $ano }}</small><div class="fs-4 fw-semibold">{{ $real($totalDespesas) }}</div></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card shadow-sm border-0 border-start border-4 border-primary h-100">
                        <div class="card-body"><small class="text-muted">Saldo em caixa no último mês aprovado</small><div class="fs-4 fw-semibold">{{ $real($saldoFinal) }}</div></div>
                    </div>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-lg-6">
                    <div class="card shadow-sm h-100">
                        <div class="card-header"><strong>Como o dinheiro foi gasto</strong></div>
                        <div class="card-body">
                            <canvas id="graficoDespesas" height="220"></canvas>
                            <ul class="list-unstyled small mt-3 mb-0">
                                @foreach ($despesas as $categoria => $d)
                                    <li class="d-flex justify-content-between">
                                        <span><span class="d-inline-block rounded-circle me-1" style="width:10px;height:10px;background:{{ $cores[$loop->index % count($cores)] }}"></span>{{ $categoria }}</span>
                                        <strong>{{ number_format($d['pct'], 1, ',', '.') }}%</strong>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card shadow-sm h-100">
                        <div class="card-header"><strong>De onde veio o dinheiro</strong></div>
                        <div class="card-body">
                            <ul class="list-unstyled small mb-0">
                                @foreach ($receitas as $categoria => $d)
                                    <li class="mb-2">
                                        <div class="d-flex justify-content-between"><span>{{ $categoria }}</span><strong>{{ number_format($d['pct'], 1, ',', '.') }}%</strong></div>
                                        <div class="progress" style="height: 6px"><div class="progress-bar bg-success" style="width: {{ $d['pct'] }}%"></div></div>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header"><strong>Mês a mês</strong></div>
                <div class="card-body"><canvas id="graficoMeses" height="80"></canvas></div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 small">
                        <thead class="table-light"><tr><th>Mês</th><th class="text-end">Entrou</th><th class="text-end">Saiu</th><th class="text-end">Saldo no fim</th><th>Parecer do Conselho</th></tr></thead>
                        <tbody>
                            @foreach ($meses as $m)
                                <tr>
                                    <td>{{ ucfirst($m->competenciaDescricao()) }}</td>
                                    <td class="text-end">{{ $real($m->receitas) }}</td>
                                    <td class="text-end">{{ $real($m->despesas) }}</td>
                                    <td class="text-end">{{ $real($m->saldo_final) }}</td>
                                    <td><span class="badge bg-{{ $m->statusCor() }}">{{ $m->statusDescricao() }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    if (typeof Chart === 'undefined') return;
                    new Chart(document.getElementById('graficoDespesas'), {
                        type: 'doughnut',
                        data: {
                            labels: @json($despesas->keys()),
                            datasets: [{ data: @json($despesas->pluck('pct')->values()), backgroundColor: @json($coresGrafico) }],
                        },
                        options: { plugins: { legend: { display: false }, tooltip: { callbacks: { label: (c) => c.label + ': ' + c.raw.toLocaleString('pt-BR') + '%' } } } },
                    });
                    new Chart(document.getElementById('graficoMeses'), {
                        type: 'bar',
                        data: {
                            labels: @json($meses->map(fn ($m) => $m->competencia->format('m/Y'))),
                            datasets: [
                                { label: 'Entrou', data: @json($meses->map(fn ($m) => (float) $m->receitas)), backgroundColor: '#198754' },
                                { label: 'Saiu', data: @json($meses->map(fn ($m) => (float) $m->despesas)), backgroundColor: '#dc3545' },
                            ],
                        },
                        options: { scales: { y: { beginAtZero: true } } },
                    });
                });
            </script>
        @endif
    </div>
@endsection
