@extends('layouts.main')

@section('title', 'ASPRA-RN - Filiações e desfiliações')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    @php
        $t = $relatorio['totais'];
        $periodos = $relatorio['periodos'];
        $nomeAgrupar = \App\Services\MovimentacaoAssociadoService::AGRUPAMENTOS[$agrupar];
        $filtro = fn (array $muda) => route('relatorios.movimentacao', array_filter(array_merge([
            'agrupar' => $agrupar, 'de' => $de->format('Y-m-d'), 'ate' => $ate->format('Y-m-d'),
            'regional' => $regionalId, 'motivo' => $motivo,
        ], $muda)));
    @endphp

    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h3 class="mb-0">Filiações e desfiliações</h3>
                <small class="text-muted">Entradas e saídas do quadro de associados por {{ mb_strtolower($nomeAgrupar) }}, de {{ $de->format('d/m/Y') }} a {{ $ate->format('d/m/Y') }}.</small>
            </div>
            <a href="{{ route('relatorios.movimentacao.exportar', request()->query()) }}" class="btn btn-outline-success">
                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Exportar (Excel)
            </a>
        </div>

        {{-- Agrupamento rápido --}}
        <div class="btn-group mb-3" role="group" aria-label="Agrupar por">
            @foreach (\App\Services\MovimentacaoAssociadoService::AGRUPAMENTOS as $chave => $nome)
                <a href="{{ route('relatorios.movimentacao', array_filter(['agrupar' => $chave, 'regional' => $restrita ? null : $regionalId, 'motivo' => $motivo])) }}"
                    class="btn btn-sm {{ $agrupar === $chave ? 'btn-primary' : 'btn-outline-primary' }}">Por {{ mb_strtolower($nome) }}</a>
            @endforeach
        </div>

        <form method="GET" class="card shadow-sm mb-3">
            <input type="hidden" name="agrupar" value="{{ $agrupar }}">
            <div class="card-body row g-2 align-items-end">
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">De</label>
                    <input type="date" name="de" value="{{ $de->format('Y-m-d') }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">Até</label>
                    <input type="date" name="ate" value="{{ $ate->format('Y-m-d') }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Regional</label>
                    <select name="regional" class="form-select form-select-sm" @disabled($restrita)>
                        @unless ($restrita) <option value="">Todas</option> @endunless
                        @foreach ($regionais as $r)
                            <option value="{{ $r->id }}" @selected($regionalId === $r->id)>{{ $r->nome }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Motivo da desfiliação</label>
                    <select name="motivo" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach (array_merge($motivos, ['Não informado']) as $m)
                            <option value="{{ $m }}" @selected($motivo === $m)>{{ $m }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-primary btn-sm w-100"><i class="bi bi-funnel me-1"></i> Filtrar</button>
                </div>
            </div>
        </form>

        <div class="row g-3 mb-4">
            @foreach ([
                ['Filiações', $t['filiacoes'], 'success', 'bi-person-plus'],
                ['Desfiliações', $t['desfiliacoes'], 'danger', 'bi-person-dash'],
                ['Refiliações', $t['refiliacoes'], 'info', 'bi-arrow-repeat'],
                ['Saldo do período', ($t['saldo'] > 0 ? '+' : '') . $t['saldo'], $t['saldo'] >= 0 ? 'primary' : 'danger', 'bi-graph-up'],
                ['Associados no quadro hoje', number_format($quadro, 0, ',', '.'), 'dark', 'bi-people'],
            ] as [$titulo, $valor, $cor, $icone])
                <div class="col-6 col-lg">
                    <div class="card shadow-sm border-0 border-start border-4 border-{{ $cor }} h-100">
                        <div class="card-body py-2">
                            <small class="text-muted"><i class="bi {{ $icone }} me-1"></i>{{ $titulo }}</small>
                            <div class="fs-4 fw-semibold">{{ $valor }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="card shadow-sm mb-4">
            <div class="card-header"><strong>Por {{ mb_strtolower($nomeAgrupar) }}</strong></div>
            <div class="card-body">
                <canvas id="graficoMovimentacao" height="95"></canvas>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-lg-7">
                <div class="card shadow-sm">
                    <div class="card-header"><strong>Tabela por {{ mb_strtolower($nomeAgrupar) }}</strong></div>
                    <div class="table-responsive" style="max-height: 420px">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light sticky-top">
                                <tr><th>Período</th><th class="text-center">Filiações</th><th class="text-center">Desfiliações</th><th class="text-center">Refiliações</th><th class="text-center">Saldo</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($periodos->reverse() as $p)
                                    <tr>
                                        <td>{{ $p['rotulo'] }}</td>
                                        <td class="text-center text-success">{{ $p['filiacoes'] ?: '–' }}</td>
                                        <td class="text-center text-danger">{{ $p['desfiliacoes'] ?: '–' }}</td>
                                        <td class="text-center">{{ $p['refiliacoes'] ?: '–' }}</td>
                                        <td class="text-center fw-semibold {{ $p['saldo'] < 0 ? 'text-danger' : '' }}">{{ $p['saldo'] > 0 ? '+' : '' }}{{ $p['saldo'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card shadow-sm mb-4">
                    <div class="card-header"><strong>Motivos das desfiliações</strong></div>
                    <ul class="list-group list-group-flush">
                        @forelse ($relatorio['motivos'] as $nome => $qtd)
                            @php $pct = $t['desfiliacoes'] ? round($qtd / $t['desfiliacoes'] * 100) : 0; @endphp
                            <li class="list-group-item">
                                <div class="d-flex justify-content-between small">
                                    <a href="{{ $filtro(['motivo' => $nome]) }}">{{ $nome }}</a>
                                    <span>{{ $qtd }} ({{ $pct }}%)</span>
                                </div>
                                <div class="progress mt-1" style="height: 6px">
                                    <div class="progress-bar bg-danger" style="width: {{ $pct }}%"></div>
                                </div>
                            </li>
                        @empty
                            <li class="list-group-item text-muted">Nenhuma desfiliação no período.</li>
                        @endforelse
                    </ul>
                </div>

                @unless ($restrita)
                    <div class="card shadow-sm">
                        <div class="card-header"><strong>Por regional</strong></div>
                        <ul class="list-group list-group-flush">
                            @forelse ($relatorio['regionais'] as $nome => $r)
                                <li class="list-group-item d-flex justify-content-between small">
                                    <span>{{ $nome }}</span>
                                    <span><span class="text-success">+{{ $r['filiacoes'] }}</span> · <span class="text-danger">−{{ $r['desfiliacoes'] }}</span></span>
                                </li>
                            @empty
                                <li class="list-group-item text-muted">Sem movimentação.</li>
                            @endforelse
                        </ul>
                    </div>
                @endunless
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header"><strong>Desfiliações do período</strong></div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>Data</th><th>Associado</th><th>Regional</th><th>Motivo</th><th>Registrado por</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($desfiliacoes as $d)
                            <tr>
                                <td class="text-nowrap">{{ $d->data->format('d/m/Y') }}</td>
                                <td>
                                    @if ($d->associado)
                                        <a href="{{ route('associado.show', $d->associado_id) }}">{{ $d->associado->nome }}</a>
                                    @else — @endif
                                    @if ($d->observacao) <div class="small text-muted">{{ \Illuminate\Support\Str::limit($d->observacao, 90) }}</div> @endif
                                </td>
                                <td class="small">{{ $d->regional?->nome ?? '—' }}</td>
                                <td class="small">{{ $d->motivo ?? 'Não informado' }}</td>
                                <td class="small">{{ $d->usuario?->name ?? ($d->origem === 'historico' ? 'Carga inicial' : '—') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted text-center py-4">Nenhuma desfiliação no período.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $desfiliacoes->links('pagination::bootstrap-5') }}</div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof Chart === 'undefined') return;
            new Chart(document.getElementById('graficoMovimentacao'), {
                data: {
                    labels: @json($periodos->pluck('rotulo')->values()),
                    datasets: [
                        { type: 'bar', label: 'Filiações', data: @json($periodos->pluck('filiacoes')->values()), backgroundColor: '#198754' },
                        { type: 'bar', label: 'Desfiliações', data: @json($periodos->pluck('desfiliacoes')->values()), backgroundColor: '#dc3545' },
                        { type: 'line', label: 'Saldo', data: @json($periodos->pluck('saldo')->values()), borderColor: '#0d6efd', backgroundColor: '#0d6efd', tension: 0.2 },
                    ],
                },
                options: { responsive: true, interaction: { mode: 'index', intersect: false }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } },
            });
        });
    </script>
@endsection
