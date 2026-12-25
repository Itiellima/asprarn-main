@extends('layouts.main')

@section('title', 'ASPRA-RN - Venda ' . $v->numero)

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4" style="max-width: 900px">
        @include('loja._menu')
        <div class="card shadow-sm mb-3">
            <div class="card-header d-flex justify-content-between"><b>Venda {{ $v->numero }}</b><span class="badge text-bg-{{ \App\Models\Loja\Venda::STATUS[$v->status][1] }}">{{ \App\Models\Loja\Venda::STATUS[$v->status][0] }}</span></div>
            <div class="card-body">
                <div class="row small mb-2">
                    <div class="col-md-6"><b>Comprador:</b> {{ $v->comprador() }} @if ($v->associado)<a href="{{ route('associado.show', $v->associado_id) }}" class="ms-1">ficha</a>@else (não associado{{ $v->comprador_telefone ? ', ' . $v->comprador_telefone : '' }})@endif</div>
                    <div class="col-md-6"><b>Pagamento:</b> {{ $v->formaDescricao() }}</div>
                    <div class="col-md-6"><b>Registrada:</b> {{ $v->created_at->format('d/m/Y H:i') }} {{ $v->origem === 'loja' ? 'pelo associado na Minha Página' : 'por ' . ($v->vendedor?->name ?? '—') }}</div>
                    <div class="col-md-6"><b>Entrega:</b> {{ $v->entregue_em ? 'entregue em ' . $v->entregue_em->format('d/m/Y H:i') : 'a entregar' }}</div>
                </div>
                <table class="table table-sm">
                    <thead><tr><th>Item</th><th class="text-end">Qtd.</th><th class="text-end">Unitário</th><th class="text-end">Subtotal</th></tr></thead>
                    <tbody>@foreach ($v->itens as $i)<tr><td>{{ $i->descricao }}@if ($i->personalizacao)<div class="small text-muted">Personalização: {{ $i->personalizacao }}</div>@endif</td><td class="text-end">{{ $i->quantidade }}</td><td class="text-end">R$ {{ number_format($i->preco_unitario, 2, ',', '.') }}</td><td class="text-end">R$ {{ number_format($i->subtotal, 2, ',', '.') }}</td></tr>@endforeach</tbody>
                    <tfoot><tr><th colspan="3" class="text-end">Total</th><th class="text-end">R$ {{ number_format($v->total, 2, ',', '.') }}</th></tr></tfoot>
                </table>
                @if ($v->cobranca)<div class="small">Cobrança <a href="{{ route('cobrancas.show', $v->cobranca) }}">{{ $v->cobranca->numero }}</a> ({{ $v->cobranca->situacao() }}){{ $v->cobranca->erro_provedor ? ' – erro no banco: ' . $v->cobranca->erro_provedor : '' }}</div>@endif
                @if ($v->status === 'cancelada')<div class="alert alert-secondary small mt-2">Cancelada: {{ $v->motivo_cancelamento }}</div>@endif
            </div>
            @if ($v->status !== 'cancelada')
                <div class="card-footer d-flex flex-wrap gap-2 justify-content-end">
                    @if ($v->status === 'paga' && !$v->entregue_em)
                        <form method="POST" action="{{ route('loja.entregar', $v) }}">@csrf<button class="btn btn-sm btn-success"><i class="bi bi-box-seam"></i> Registrar entrega</button></form>
                    @endif
                    <form method="POST" action="{{ route('loja.cancelar', $v) }}" class="d-flex gap-1" onsubmit="return confirm('Cancelar a venda? Os produtos voltam ao estoque.')">@csrf
                        <input name="motivo" class="form-control form-control-sm" placeholder="Motivo do cancelamento" required maxlength="300">
                        <button class="btn btn-sm btn-outline-danger text-nowrap">Cancelar venda</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
@endsection
