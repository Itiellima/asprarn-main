@extends('financeiro.components.layout')

@section('financeiro-content-header')
    Cobrança {{ $c->numero }}
@endsection

@section('financeiro-content')
    <a href="{{ route('cobrancas.index') }}" class="small">← Cobranças</a>
    @if (session('success'))<div class="alert alert-success mt-2">{{ session('success') }}</div>@endif
    @if (session('error'))<div class="alert alert-danger mt-2">{{ session('error') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger mt-2">{{ $errors->first() }}</div>@endif

    <div class="row g-3 mt-1">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-body small">
                    <div class="d-flex justify-content-between"><h5 class="mb-1">{{ $c->descricao }}</h5><span class="badge bg-{{ $c->cor() }} align-self-start">{{ $c->situacao() }}</span></div>
                    <p class="mb-2">{{ $c->associado?->nome }} · {{ $c->tipo?->nome }}</p>
                    <dl class="row mb-0">
                        <dt class="col-4">Valor</dt><dd class="col-8">R$ {{ number_format($c->valor, 2, ',', '.') }}</dd>
                        <dt class="col-4">Vencimento</dt><dd class="col-8">{{ $c->vencimento->format('d/m/Y') }}</dd>
                        @if ($c->competencia)<dt class="col-4">Mês de referência</dt><dd class="col-8">{{ $c->competencia->format('m/Y') }}</dd>@endif
                        <dt class="col-4">Provedor</dt><dd class="col-8">{{ \App\Models\CobrancaConfig::PROVEDORES[$c->provedor][0] ?? $c->provedor }} {{ $c->provedor_id ? '· ' . $c->provedor_id : '' }}</dd>
                        @if ($c->link_pagamento)<dt class="col-4">Link de pagamento</dt><dd class="col-8"><a href="{{ $c->link_pagamento }}" target="_blank" rel="noopener">abrir</a></dd>@endif
                        @if ($c->linha_digitavel)<dt class="col-4">Linha digitável</dt><dd class="col-8 font-monospace">{{ $c->linha_digitavel }}</dd>@endif
                        @if ($c->pix_copia_cola)<dt class="col-4">Pix copia e cola</dt><dd class="col-8 font-monospace text-break">{{ $c->pix_copia_cola }}</dd>@endif
                        @if ($c->status === 'paga')<dt class="col-4">Pago</dt><dd class="col-8">{{ $c->pago_em?->format('d/m/Y') }} · R$ {{ number_format($c->valor_pago, 2, ',', '.') }} · {{ $formas[$c->forma_pagamento] ?? $c->forma_pagamento }} ({{ ['provedor' => 'aviso do banco', 'extrato' => 'extrato OFX', 'manual' => 'baixa manual'][$c->baixa_origem] ?? $c->baixa_origem }})</dd>@endif
                        @if ($c->observacao)<dt class="col-4">Observação</dt><dd class="col-8">{{ $c->observacao }}</dd>@endif
                    </dl>
                    @if ($c->erro_provedor)
                        <div class="alert alert-danger py-1 mt-2 mb-0">O provedor não registrou: {{ $c->erro_provedor }}
                            <form method="POST" action="{{ route('cobrancas.reenviar', $c) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-danger py-0 ms-2">Tentar de novo</button></form></div>
                    @endif
                </div>
            </div>
        </div>
        @if ($c->status === 'pendente')
            <div class="col-lg-5">
                <form method="POST" action="{{ route('cobrancas.baixar', $c) }}" class="card mb-3">@csrf
                    <div class="card-header"><strong>Dar baixa (pagamento recebido)</strong></div>
                    <div class="card-body row g-2 small">
                        <div class="col-6"><label class="form-label">Data</label><input type="date" name="pago_em" class="form-control form-control-sm" value="{{ now()->toDateString() }}" required></div>
                        <div class="col-6"><label class="form-label">Valor</label><input type="number" step="0.01" name="valor_pago" class="form-control form-control-sm" value="{{ $c->valor }}" required></div>
                        <div class="col-12"><label class="form-label">Forma</label><select name="forma" class="form-select form-select-sm">@foreach ($formas + ['dinheiro' => 'Dinheiro'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                    </div>
                    <div class="card-footer text-end"><button class="btn btn-sm btn-success">Registrar pagamento</button></div>
                </form>
                <form method="POST" action="{{ route('cobrancas.cancelar', $c) }}" class="card">@csrf
                    <div class="card-body small d-flex gap-2"><input name="motivo" class="form-control form-control-sm" placeholder="Motivo do cancelamento" required minlength="5">
                        <button class="btn btn-sm btn-outline-danger text-nowrap">Cancelar cobrança</button></div>
                </form>
            </div>
        @endif
    </div>
@endsection
