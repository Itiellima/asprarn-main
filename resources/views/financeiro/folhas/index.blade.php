@extends('layouts.main')

@section('title', 'ASPRA-RN - Folha de consignações')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    @php $real = fn ($v) => $v === null ? '—' : 'R$ ' . number_format((float) $v, 2, ',', '.'); @endphp

    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h3 class="mb-0">Folha de consignações</h3>
                <small class="text-muted">Planilhas mensais do Governo do RN (Consig) com os descontos dos associados.</small>
            </div>
            <a href="{{ route('folhas.create') }}" class="btn btn-primary"><i class="bi bi-upload me-1"></i> Importar folha do mês</a>
        </div>

        @if (session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
        @if (session('error')) <div class="alert alert-danger">{{ session('error') }}</div> @endif

        @if ($evolucao->count() > 1)
            <div class="card shadow-sm mb-4">
                <div class="card-header"><strong>Evolução das folhas confirmadas</strong></div>
                <div class="card-body">
                    <canvas id="graficoFolhas" height="90"></canvas>
                </div>
            </div>
            <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    if (typeof Chart === 'undefined') return;
                    new Chart(document.getElementById('graficoFolhas'), {
                        data: {
                            labels: @json($evolucao->map(fn ($f) => $f->competencia->format('m/Y'))),
                            datasets: [
                                { type: 'bar', label: 'Associados descontados', data: @json($evolucao->pluck('qtd_cpfs')), backgroundColor: '#0d6efd', yAxisID: 'y' },
                                { type: 'line', label: 'Líquido recebido (R$)', data: @json($evolucao->map(fn ($f) => (float) ($f->valor_liquido ?? $f->valor_bruto))), borderColor: '#198754', yAxisID: 'y1' },
                            ],
                        },
                        options: { scales: { y: { beginAtZero: true, position: 'left' }, y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false } } } },
                    });
                });
            </script>
        @endif

        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Competência</th>
                            <th class="text-center">Associados</th>
                            <th class="text-end">Bruto</th>
                            <th class="text-end">Retenção</th>
                            <th class="text-end">Líquido</th>
                            <th>Situação</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($folhas as $folha)
                            <tr class="{{ $folha->status === 'cancelada' ? 'text-muted' : '' }}">
                                <td class="fw-semibold text-capitalize">{{ $folha->competenciaDescricao() }}</td>
                                <td class="text-center">{{ $folha->qtd_cpfs }} <small class="text-muted">({{ $folha->qtd_descontos }} descontos)</small></td>
                                <td class="text-end">{{ $real($folha->valor_bruto) }}</td>
                                <td class="text-end text-danger">{{ $real($folha->valor_retencao) }}</td>
                                <td class="text-end fw-semibold">{{ $real($folha->valor_liquido) }}</td>
                                <td>
                                    <span class="badge bg-{{ $folha->statusCor() }}">{{ $folha->statusDescricao() }}</span>
                                    <div class="small text-muted">
                                        @if ($folha->confirmado_em)
                                            por {{ $folha->confirmador?->name }} em {{ $folha->confirmado_em->format('d/m/Y') }}
                                        @else
                                            importada por {{ $folha->importador?->name }} em {{ $folha->created_at->format('d/m/Y') }}
                                        @endif
                                    </div>
                                </td>
                                <td class="text-end"><a href="{{ route('folhas.show', $folha) }}" class="btn btn-sm btn-outline-primary">Abrir</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-5">Nenhuma folha importada ainda.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $folhas->links('pagination::bootstrap-5') }}</div>
    </div>
@endsection
