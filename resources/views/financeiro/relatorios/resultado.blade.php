@extends('financeiro.components.layout')

@section('financeiro-content-header')
    Resultado do período
@endsection

@section('financeiro-content')
    @php
        $real = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
        $pct = fn ($v, $total) => $total > 0 ? number_format($v / $total * 100, 1, ',', '.') . '%' : '—';
    @endphp

    <form method="GET" class="row g-2 align-items-end mb-3">
        <div class="col-6 col-md-3">
            <label class="form-label small mb-1">De</label>
            <input type="date" name="de" value="{{ $de->format('Y-m-d') }}" class="form-control form-control-sm">
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label small mb-1">Até</label>
            <input type="date" name="ate" value="{{ $ate->format('Y-m-d') }}" class="form-control form-control-sm">
        </div>
        <div class="col-md-2">
            <button class="btn btn-primary btn-sm w-100">Ver</button>
        </div>
        <div class="col-md-4 small text-muted">
            Considera o que foi efetivamente recebido e pago no período (data de pagamento).
        </div>
    </form>

    <div class="row g-3 mb-3">
        @foreach ([
            ['Saldo no início', $r['saldo_inicial'], 'secondary'],
            ['Receitas', $r['receitas'], 'success'],
            ['Despesas', $r['despesas'], 'danger'],
            ['Resultado', $r['resultado'], $r['resultado'] >= 0 ? 'primary' : 'danger'],
            ['Saldo no fim', $r['saldo_final'], 'dark'],
        ] as [$titulo, $valor, $cor])
            <div class="col-6 col-lg">
                <div class="card shadow-sm border-0 border-start border-4 border-{{ $cor }} h-100">
                    <div class="card-body py-2">
                        <small class="text-muted">{{ $titulo }}</small>
                        <div class="fs-5 fw-semibold">{{ $real($valor) }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        @foreach ([['Receitas por categoria', 'receitas_por_categoria', $r['receitas'], 'success'], ['Despesas por categoria', 'despesas_por_categoria', $r['despesas'], 'danger']] as [$titulo, $chave, $total, $cor])
            <div class="col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header"><strong>{{ $titulo }}</strong></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th>Categoria</th><th class="text-center">Lanç.</th><th class="text-end">Valor</th><th class="text-end">%</th></tr></thead>
                            <tbody>
                                @forelse ($r[$chave] as $categoria => $d)
                                    <tr>
                                        <td>
                                            {{ $categoria }}
                                            <div class="progress mt-1" style="height: 4px"><div class="progress-bar bg-{{ $cor }}" style="width: {{ $total > 0 ? $d['valor'] / $total * 100 : 0 }}%"></div></div>
                                        </td>
                                        <td class="text-center">{{ $d['qtd'] }}</td>
                                        <td class="text-end text-nowrap">{{ $real($d['valor']) }}</td>
                                        <td class="text-end">{{ $pct($d['valor'], $total) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-muted text-center">Nada no período.</td></tr>
                                @endforelse
                            </tbody>
                            <tfoot class="table-light"><tr><th colspan="2">Total</th><th class="text-end text-nowrap">{{ $real($total) }}</th><th></th></tr></tfoot>
                        </table>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 mt-1">
        <div class="col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header"><strong>Por conta bancária</strong></div>
                <ul class="list-group list-group-flush">
                    @forelse ($r['por_conta'] as $conta => $c)
                        <li class="list-group-item d-flex justify-content-between small">
                            <span>{{ $conta }}</span>
                            <span><span class="text-success">+{{ $real($c['entradas']) }}</span> · <span class="text-danger">−{{ $real($c['saidas']) }}</span></span>
                        </li>
                    @empty
                        <li class="list-group-item text-muted small">Nada no período.</li>
                    @endforelse
                </ul>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header"><strong>Em aberto até {{ $ate->format('d/m/Y') }}</strong></div>
                <ul class="list-group list-group-flush small">
                    <li class="list-group-item d-flex justify-content-between"><span>A receber (vencido ou vencendo)</span><span>{{ $real($r['pendentes_ate_o_fim']['a_receber']) }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>A pagar (vencido ou vencendo)</span><span>{{ $real($r['pendentes_ate_o_fim']['a_pagar']) }}</span></li>
                </ul>
            </div>
        </div>
    </div>
@endsection
