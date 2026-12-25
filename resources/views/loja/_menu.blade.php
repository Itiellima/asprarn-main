<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <h3 class="mb-0 me-3"><i class="bi bi-bag"></i> Loja da ASPRA</h3>
    <a href="{{ route('loja.index') }}" class="btn btn-sm {{ request()->routeIs('loja.index') ? 'btn-primary' : 'btn-outline-primary' }}">Vendas</a>
    <a href="{{ route('loja.nova') }}" class="btn btn-sm {{ request()->routeIs('loja.nova') ? 'btn-primary' : 'btn-outline-primary' }}"><i class="bi bi-plus-lg"></i> Nova venda</a>
    <a href="{{ route('loja.produtos') }}" class="btn btn-sm {{ request()->routeIs('loja.produtos') ? 'btn-primary' : 'btn-outline-primary' }}">Produtos e estoque</a>
</div>
@if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
