@extends('layouts.main')

@section('title', 'ASPRA-RN - Transparência')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    @php
        $real = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
        $cores = ['#0d6efd', '#dc3545', '#198754', '#ffc107', '#6f42c1', '#fd7e14', '#20c997', '#6c757d', '#0dcaf0', '#d63384'];
        $coresGrafico = collect(range(0, max(($grupos ?? collect())->count(), 1) - 1))->map(fn ($i) => $cores[$i % count($cores)])->all();
    @endphp

    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h3 class="mb-0">Transparência – contas da ASPRA</h3>
                <small class="text-muted">Para onde vai o dinheiro da associação. Mostra só as contas já aprovadas (Conselho Fiscal, Conselho Deliberativo ou Assembleia Geral) e liberadas para divulgação pela Diretoria.</small>
            </div>
            @hasanyrole('presidente|presidente_deliberativo|financeiro')
                <a href="{{ route('transparencia.config.index') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-gear"></i> Divulgação, períodos e instâncias</a>
            @endhasanyrole
        </div>

        <form method="GET" class="card card-body shadow-sm mb-3" id="escolha-periodo">
            <div class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small fw-semibold mb-1">Ver as contas por</label>
                    <div class="d-flex flex-wrap gap-1">
                        @foreach ($ligadas as $k => $nome)
                            <a href="{{ route('transparencia.index', ['periodicidade' => $k]) }}" class="btn btn-sm {{ $k === $periodicidade ? 'btn-primary' : 'btn-outline-primary' }}">{{ $nome }}</a>
                        @endforeach
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold mb-1">Período</label>
                    <input type="hidden" name="periodicidade" value="{{ $periodicidade }}">
                    <select name="periodo" class="form-select form-select-sm" onchange="this.form.submit()" @disabled($periodos->isEmpty())>
                        @forelse ($periodos as $p)
                            <option value="{{ $p['chave'] }}" @selected($periodo && $p['chave'] === $periodo['chave'])>{{ $p['nome'] }}</option>
                        @empty
                            <option>Nenhum período aprovado ainda</option>
                        @endforelse
                    </select>
                </div>
                <div class="col-md-3 small text-muted">
                    @if (in_array($periodicidade, ['mensal', 'bimestral', 'trimestral', 'quadrimestral', 'semestral'], true))
                        Só aparecem períodos com todos os meses aprovados.
                    @elseif ($periodicidade === 'mandato')
                        Contas do mandato aprovadas em Assembleia Geral ou pelo Conselho Deliberativo.
                    @else
                        O ano em andamento aparece como parcial.
                    @endif
                </div>
            </div>
        </form>

        @if (!$periodo)
            <div class="alert alert-info">
                @if ($periodicidade === 'mandato') Ainda não há contas de mandato aprovadas.
                @else Ainda não há {{ ['mensal' => 'mês', 'bimestral' => 'bimestre', 'trimestral' => 'trimestre', 'quadrimestral' => 'quadrimestre', 'semestral' => 'semestre', 'anual' => 'ano'][$periodicidade] }} com as contas aprovadas. @endif
            </div>
        @else
            <div class="mb-3">
                <h5 class="mb-1">{{ $periodo['nome'] }}</h5>
                @foreach ($periodo['decisoes'] as $dec)
                    <span class="badge text-bg-{{ $dec->resultadoCor() }} me-1 mb-1"><i class="bi bi-patch-check"></i> {{ $dec->selo() }}</span>
                    @if ($dec->ata_caminho)<a href="{{ route('transparencia.ata', $dec) }}" class="small me-2"><i class="bi bi-file-earmark-pdf"></i> Ata</a>@endif
                @endforeach
                @if ($periodo['parcial'])<span class="badge text-bg-light border">Parcial: {{ $periodo['meses']->count() }} {{ $periodo['meses']->count() === 1 ? 'mês aprovado' : 'meses aprovados' }}</span>@endif
            </div>
            @php $rotulo = $periodo['nome']; @endphp
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="card shadow-sm border-0 border-start border-4 border-success h-100">
                        <div class="card-body"><small class="text-muted">Entrou no período</small><div class="fs-4 fw-semibold">{{ $real($totalReceitas) }}</div></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card shadow-sm border-0 border-start border-4 border-danger h-100">
                        <div class="card-body"><small class="text-muted">Saiu no período</small><div class="fs-4 fw-semibold">{{ $real($totalDespesas) }}</div></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card shadow-sm border-0 border-start border-4 border-primary h-100">
                        <div class="card-body"><small class="text-muted">Saldo em caixa no fim do período</small><div class="fs-4 fw-semibold">{{ $real($saldoFinal) }}</div></div>
                    </div>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-lg-6">
                    <div class="card shadow-sm h-100">
                        <div class="card-header"><strong>Como o dinheiro foi gasto</strong></div>
                        <div class="card-body">
                            @if (($pctBeneficio ?? 0) > 0)
                                <div class="alert py-2 text-white mb-3" style="background:#0a499c">
                                    <i class="bi bi-heart-pulse"></i> <b>{{ number_format($pctBeneficio, 1, ',', '.') }}%</b> das despesas foram para <b>benefícios aos associados</b> ({{ $real($valorBeneficio) }}).
                                </div>
                            @endif
                            <canvas id="graficoDespesas" height="220"></canvas>
                            <div class="small mt-3">
                                @foreach ($grupos as $nomeGrupo => $g)
                                    <details class="mb-1" @if ($g['beneficio']) open @endif>
                                        <summary class="d-flex justify-content-between" style="cursor:pointer">
                                            <span><span class="d-inline-block rounded-circle me-1" style="width:10px;height:10px;background:{{ $cores[$loop->index % count($cores)] }}"></span>
                                                <b>{{ $nomeGrupo }}</b>@if ($g['beneficio']) <span class="badge text-bg-success">benefício ao associado</span>@endif</span>
                                            <strong>{{ number_format($g['pct'], 1, ',', '.') }}%</strong>
                                        </summary>
                                        <ul class="list-unstyled ms-4 mb-1 text-muted">
                                            @foreach ($g['categorias'] as $cat => $d)
                                                <li class="d-flex justify-content-between"><span>{{ $cat }}</span><span>{{ number_format($d['pct'], 1, ',', '.') }}%</span></li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @endforeach
                            </div>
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
                        <thead class="table-light"><tr><th>Mês</th><th class="text-end">Entrou</th><th class="text-end">Saiu</th><th class="text-end">Saldo no fim</th><th>Aprovado por</th></tr></thead>
                        <tbody>
                            @foreach ($meses as $m)
                                <tr>
                                    <td>{{ ucfirst($m->competenciaDescricao()) }}</td>
                                    <td class="text-end">{{ $real($m->receitas) }}</td>
                                    <td class="text-end">{{ $real($m->despesas) }}</td>
                                    <td class="text-end">{{ $real($m->saldo_final) }}</td>
                                    <td>@php $df = $m->decisao_final; @endphp
                                        @if ($df['decisao'])<span class="badge text-bg-{{ $df['decisao']->resultadoCor() }}">{{ $df['decisao']->resultadoDescricao() }}</span>
                                        @else<span class="badge bg-{{ $m->statusCor() }}">{{ $m->statusDescricao() }} pelo Conselho Fiscal</span>@endif</td>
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
                            labels: @json($grupos->keys()),
                            datasets: [{ data: @json($grupos->pluck('pct')->values()), backgroundColor: @json($coresGrafico) }],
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
