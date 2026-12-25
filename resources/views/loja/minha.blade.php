@extends('layouts.main')

@section('title', 'ASPRA-RN - Loja da ASPRA')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4" style="max-width: 1100px">
        @include('minha-area._topo', ['titulo' => 'Loja da ASPRA'])
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
        @if (!$formas)
            <div class="alert alert-info">As compras pela Minha Página ainda não estão abertas. Fale com a ASPRA para comprar no balcão.</div>
        @endif
        <div class="row g-3">
            @forelse ($produtos as $p)
                <div class="col-sm-6 col-lg-4">
                    <form method="POST" action="{{ route('minha-area.loja.comprar', $p) }}" class="card h-100 shadow-sm">@csrf
                        @if ($p->fotoUrl())<img src="{{ $p->fotoUrl() }}" class="card-img-top" alt="{{ $p->nome }}" style="height:180px;object-fit:cover">@else<div class="text-center py-4 text-primary" style="font-size:3rem;background:rgba(10,73,156,.06)"><i class="bi bi-bag-heart"></i></div>@endif
                        <div class="card-body">
                            @if ($p->categoria)<div class="small text-muted">{{ $p->categoria }}</div>@endif
                            <div class="fw-semibold">{{ $p->nome }}</div>
                            <div class="small">{{ $p->descricao }}</div>
                            <div class="fs-5 fw-bold mt-1" style="color:#0a499c">R$ {{ number_format($p->preco, 2, ',', '.') }}</div>
                            @if ($p->parcelas_max > 1)<div class="small text-muted">ou em até {{ $p->parcelasPara((float) $p->preco) }}x no cartão</div>@endif
                            @if ($p->sob_encomenda)<span class="badge text-bg-info">Sob encomenda</span>@elseif ($p->estoque !== null && $p->estoque <= 3)<span class="badge text-bg-warning">{{ $p->estoque > 0 ? 'Últimas ' . $p->estoque . ' unidades' : 'Esgotado' }}</span>@endif
                            @if ($formas && $p->disponivel())
                                <div class="row g-1 mt-2">
                                    <div class="col-4"><input name="quantidade" type="number" min="1" max="20" value="1" class="form-control form-control-sm" aria-label="Quantidade"></div>
                                    <div class="col-8"><select name="forma" class="form-select form-select-sm forma">@foreach ($formas as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></div>
                                    @if ($p->parcelas_max > 1 && isset($formas['cartao']))
                                        <div class="col-12"><select name="parcelas" class="form-select form-select-sm parcelas" aria-label="Parcelas">@for ($i = 1; $i <= $p->parcelasPara((float) $p->preco); $i++)<option value="{{ $i }}">{{ $i }}x de R$ {{ number_format($p->preco / $i, 2, ',', '.') }}{{ $i > 1 ? ' (cartão)' : '' }}</option>@endfor</select></div>
                                    @endif
                                    @if (str_contains(mb_strtolower($p->nome . ' ' . $p->descricao), 'personaliz'))
                                        <div class="col-12"><input name="personalizacao" class="form-control form-control-sm" maxlength="200" placeholder="Personalização (ex.: nome a gravar)"></div>
                                    @endif
                                </div>
                            @endif
                        </div>
                        @if ($formas && $p->disponivel())<div class="card-footer"><button class="btn btn-primary btn-sm w-100"><i class="bi bi-bag-check"></i> Comprar</button></div>@endif
                    </form>
                </div>
            @empty
                <div class="col-12 text-muted">Nenhum produto à venda no momento.</div>
            @endforelse
        </div>

        @if ($compras->isNotEmpty())
            <h5 class="mt-4">Meus pedidos</h5>
            <div class="list-group shadow-sm">
                @foreach ($compras as $v)
                    <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div><b>{{ $v->numero }}</b> · {{ $v->itens->map(fn ($i) => $i->quantidade . 'x ' . $i->descricao)->join(', ') }}
                            <div class="small text-muted">R$ {{ number_format($v->total, 2, ',', '.') }} · {{ $v->formaDescricao() }} · {{ $v->created_at->format('d/m/Y') }}{{ $v->entregue_em ? ' · entregue' : '' }}</div></div>
                        <div class="d-flex gap-1 align-items-center">
                            <span class="badge text-bg-{{ \App\Models\Loja\Venda::STATUS[$v->status][1] }}">{{ \App\Models\Loja\Venda::STATUS[$v->status][0] }}</span>
                            @if ($v->status === 'pendente' && $v->cobranca)
                                <a href="{{ route('minhas-cobrancas.show', $v->cobranca) }}" class="btn btn-sm btn-success">Pagar</a>
                                <form method="POST" action="{{ route('minha-area.loja.cancelar', $v) }}" onsubmit="return confirm('Cancelar este pedido?')">@csrf<button class="btn btn-sm btn-outline-secondary">Cancelar</button></form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endsection
