@extends('layouts.main')

@section('title', 'ASPRA-RN - Produtos da loja')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4">
        @include('loja._menu')
        @foreach ($produtos->push(new \App\Models\Loja\Produto(['ativo' => true, 'na_loja' => true, 'parcelas_max' => 1])) as $p)
            <form method="POST" enctype="multipart/form-data" action="{{ $p->exists ? route('loja.produtos.update', $p) : route('loja.produtos.store') }}" class="card shadow-sm mb-3 {{ $p->exists && !$p->ativo ? 'opacity-50' : '' }}">@csrf @if ($p->exists) @method('PUT') @endif
                <div class="card-header d-flex justify-content-between" @unless ($p->exists) style="background:#0a499c;color:#fff" @endunless>
                    <b>{{ $p->exists ? $p->nome : 'Novo produto' }}</b>
                    @if ($p->exists)<span class="small">{{ $p->sob_encomenda ? 'sob encomenda' : ($p->estoque === null ? 'sem controle de estoque' : 'estoque: ' . $p->estoque) }}</span>@endif
                </div>
                <div class="card-body row g-2">
                    @if ($p->fotoUrl())<div class="col-md-1"><img src="{{ $p->fotoUrl() }}" alt="" class="img-fluid rounded"></div>@endif
                    <div class="col-md-4"><label class="form-label small">Nome</label><input name="nome" class="form-control form-control-sm" required maxlength="150" value="{{ $p->nome }}" placeholder="Ex.: Faca personalizada ASPRA"></div>
                    <div class="col-md-2"><label class="form-label small">Categoria</label><input name="categoria" class="form-control form-control-sm" maxlength="60" value="{{ $p->categoria }}" placeholder="Brindes"></div>
                    <div class="col-md-2"><label class="form-label small">Preço associado (R$)</label><input name="preco" type="number" step="0.01" min="0.01" class="form-control form-control-sm" required value="{{ $p->preco }}"></div>
                    <div class="col-md-2"><label class="form-label small">Preço não associado</label><input name="preco_publico" type="number" step="0.01" class="form-control form-control-sm" value="{{ $p->preco_publico }}" placeholder="igual"></div>
                    <div class="col-md-1"><label class="form-label small">Estoque</label><input name="estoque" type="number" min="0" class="form-control form-control-sm" value="{{ $p->estoque }}" placeholder="—"></div>
                    <div class="col-md-6"><label class="form-label small">Descrição</label><input name="descricao" class="form-control form-control-sm" maxlength="2000" value="{{ $p->descricao }}"></div>
                    <div class="col-md-2"><label class="form-label small">Parcelas no cartão (até)</label><select name="parcelas_max" class="form-select form-select-sm">@for ($i = 1; $i <= 12; $i++)<option value="{{ $i }}" @selected((int) $p->parcelas_max === $i)>{{ $i }}x</option>@endfor</select></div>
                    <div class="col-md-2"><label class="form-label small">Parcela mínima (R$)</label><input name="parcela_minima" type="number" step="0.01" min="0" class="form-control form-control-sm" value="{{ $p->parcela_minima }}"></div>
                    <div class="col-md-2"><label class="form-label small">Foto</label><input name="foto" type="file" accept="image/*" class="form-control form-control-sm"></div>
                    <div class="col-12 d-flex flex-wrap gap-3 small">
                        <label><input type="checkbox" name="na_loja" value="1" @checked($p->na_loja)> Aparece na Minha Página (associado compra)</label>
                        <label><input type="checkbox" name="sob_encomenda" value="1" @checked($p->sob_encomenda)> Sob encomenda (não baixa estoque)</label>
                        <label><input type="checkbox" name="ativo" value="1" @checked($p->ativo)> Ativo</label>
                    </div>
                </div>
                <div class="card-footer text-end"><button class="btn btn-sm btn-primary">{{ $p->exists ? 'Salvar' : 'Cadastrar produto' }}</button></div>
            </form>
        @endforeach
    </div>
@endsection
