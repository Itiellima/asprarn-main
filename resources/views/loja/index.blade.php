@extends('layouts.main')

@section('title', 'ASPRA-RN - Loja')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4">
        @include('loja._menu')
        <div class="row g-2 mb-3 text-center">
            @foreach ([['Vendido no mês (pago)', 'R$ ' . number_format($resumo['mes'], 2, ',', '.'), 'bi-cash-coin'], ['Aguardando pagamento', $resumo['pendentes'], 'bi-hourglass-split'], ['Pagas a entregar', $resumo['entregar'], 'bi-box-seam'], ['Produtos com estoque baixo', $resumo['estoque_baixo'], 'bi-exclamation-triangle']] as [$r, $v, $i])
                <div class="col-6 col-md-3"><div class="card shadow-sm"><div class="card-body py-2"><i class="bi {{ $i }} text-primary"></i> <b class="fs-5">{{ $v }}</b><div class="small text-muted">{{ $r }}</div></div></div></div>
            @endforeach
        </div>
        <form class="row g-2 mb-3">
            <div class="col-md-5"><input name="busca" value="{{ request('busca') }}" class="form-control form-control-sm" placeholder="Número da venda ou nome do comprador"></div>
            <div class="col-md-3"><select name="status" class="form-select form-select-sm"><option value="">Todas</option>@foreach (\App\Models\Loja\Venda::STATUS as $k => [$n])<option value="{{ $k }}" @selected(request('status') === $k)>{{ $n }}</option>@endforeach</select></div>
            <div class="col-md-2"><button class="btn btn-sm btn-outline-primary w-100">Filtrar</button></div>
        </form>
        <div class="table-responsive"><table class="table table-sm table-hover bg-white shadow-sm align-middle">
            <thead><tr><th>Venda</th><th>Data</th><th>Comprador</th><th>Itens</th><th class="text-end">Total</th><th>Pagamento</th><th>Situação</th><th></th></tr></thead>
            <tbody>
                @forelse ($vendas as $v)
                    <tr>
                        <td>{{ $v->numero }}@if ($v->origem === 'loja')<div><span class="badge text-bg-info">Minha Página</span></div>@endif</td>
                        <td class="text-nowrap">{{ $v->created_at->format('d/m/Y H:i') }}</td>
                        <td>{{ $v->comprador() }}@unless ($v->associado_id)<div class="small text-muted">não associado</div>@endunless</td>
                        <td class="small">{{ $v->itens->map(fn ($i) => $i->quantidade . 'x ' . $i->descricao)->join(', ') }}</td>
                        <td class="text-end text-nowrap">R$ {{ number_format($v->total, 2, ',', '.') }}</td>
                        <td class="small">{{ $v->formaDescricao() }}</td>
                        <td><span class="badge text-bg-{{ \App\Models\Loja\Venda::STATUS[$v->status][1] }}">{{ \App\Models\Loja\Venda::STATUS[$v->status][0] }}</span>@if ($v->entregue_em)<div class="small text-success">entregue</div>@endif</td>
                        <td><a href="{{ route('loja.show', $v) }}" class="btn btn-sm btn-outline-primary">Abrir</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-muted">Nenhuma venda ainda.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        {{ $vendas->links() }}
    </div>
@endsection
