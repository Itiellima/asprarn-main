@extends('financeiro.components.layout')

@section('financeiro-content-header')
    {{ $fatura->titulo() }} – {{ $fatura->cartao->nome }} •••• {{ $fatura->cartao->final }}
@endsection

@section('financeiro-content')
    @php $real = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.'); [$sit, $cor] = $fatura->situacao(); @endphp

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="card card-body text-center"><small class="text-muted">Fecha em</small><b>{{ $fatura->fechamento->format('d/m/Y') }}</b></div></div>
        <div class="col-md-3"><div class="card card-body text-center"><small class="text-muted">Vence em</small><b>{{ $fatura->vencimento->format('d/m/Y') }}</b></div></div>
        <div class="col-md-3"><div class="card card-body text-center"><small class="text-muted">Total</small><b class="fs-5">{{ $real($fatura->total()) }}</b></div></div>
        <div class="col-md-3"><div class="card card-body text-center"><small class="text-muted">Situação</small><span class="badge text-bg-{{ $cor }} fs-6">{{ $sit }}</span></div></div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>Data da compra</th><th>Descrição</th><th>Categoria</th><th class="text-end">Valor</th><th>Situação</th><th></th></tr></thead>
            <tbody>
            @forelse ($fatura->lancamentos as $l)
                <tr>
                    <td>{{ $l->data_lancamento->format('d/m/Y') }}</td>
                    <td>{{ $l->descricao }}</td>
                    <td>{{ $l->categoria?->nome ?? $l->categoria_nome ?? '—' }}</td>
                    <td class="text-end">{{ $real($l->valor) }}</td>
                    <td><span class="badge text-bg-{{ $l->situacao === 'pago' ? 'success' : 'secondary' }}">{{ $l->situacao === 'pago' ? 'Paga' : 'A pagar' }}</span></td>
                    <td><a href="{{ route('contas-a-pagar.edit', $l->id) }}" class="small">Classificar</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-muted text-center py-3">Nenhuma compra nesta fatura.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>

    @if ($fatura->status === \App\Models\FinanceiroFatura::PAGA)
        <div class="alert alert-success d-flex justify-content-between align-items-center">
            <span>Fatura paga em {{ $fatura->pago_em->format('d/m/Y') }}{{ $fatura->conta ? ' pela conta ' . $fatura->conta->nome : '' }}.</span>
            <form method="POST" action="{{ route('financeiro.cartoes.reabrir', $fatura) }}" onsubmit="return confirm('Desfazer o pagamento desta fatura?')">@csrf
                <button class="btn btn-sm btn-outline-danger">Desfazer pagamento</button></form>
        </div>
    @elseif ($fatura->lancamentos->isNotEmpty())
        <div class="card card-body">
            <form method="POST" action="{{ route('financeiro.cartoes.pagar', $fatura) }}" class="row g-2 align-items-end">@csrf
                <div class="col-md-3"><label class="form-label small mb-0">Data do pagamento</label><input type="date" name="data_pagamento" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                <div class="col-md-5"><label class="form-label small mb-0">Conta que pagou</label>
                    <select name="conta_id" class="form-select form-select-sm"><option value="">Selecione</option>@foreach ($contas as $ct)<option value="{{ $ct->id }}" @selected($fatura->cartao->conta_pagamento_id == $ct->id)>{{ $ct->nome }}</option>@endforeach</select></div>
                <div class="col-md-4"><button class="btn btn-sm btn-success w-100"><i class="bi bi-check2-circle"></i> Pagar fatura ({{ $real($fatura->total()) }})</button></div>
            </form>
        </div>
    @endif

    <a href="{{ route('financeiro.cartoes.index') }}" class="btn btn-sm btn-secondary mt-3">Voltar</a>
@endsection
