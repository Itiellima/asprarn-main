@extends('financeiro.components.layout')

@section('financeiro-content-header')
    Grupos de despesas
@endsection

@section('financeiro-content')
    <p class="text-muted small">Dê nome aos grupos, marque os que são <b>benefício ao associado</b> e escolha as categorias de cada um.
        A Transparência mostra o gasto por grupo e destaca quanto foi para benefícios aos associados.</p>

    @if ($semGrupo->isNotEmpty())
        <div class="alert alert-warning small">Categorias de despesa sem grupo (aparecem como "Outras despesas"): {{ $semGrupo->pluck('nome')->join(', ') }}.</div>
    @endif

    @php $todas = \App\Models\FinanceiroCategoria::where('tipo', 'despesa')->orderBy('nome')->get(); @endphp
    @foreach ($grupos as $g)
        <div class="card shadow-sm mb-3 {{ $g->ativo ? '' : 'opacity-50' }}">
            <div class="card-header d-flex justify-content-between align-items-center {{ $g->beneficio_associado ? 'text-white' : '' }}" style="{{ $g->beneficio_associado ? 'background:#0a499c' : '' }}">
                <span class="fw-semibold">{{ $g->nome }}</span>
                @if ($g->beneficio_associado)<span class="badge text-bg-light">Benefício ao associado</span>@endif
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('financeiro.grupos.update', $g) }}" class="row g-2">@csrf @method('PUT')
                    <div class="col-md-5"><label class="form-label small mb-0">Nome do grupo</label><input name="nome" value="{{ $g->nome }}" class="form-control form-control-sm" required maxlength="100"></div>
                    <div class="col-md-7"><label class="form-label small mb-0">Descrição (opcional)</label><input name="descricao" value="{{ $g->descricao }}" class="form-control form-control-sm" maxlength="255"></div>
                    <div class="col-12">
                        <label class="form-label small mb-0">Categorias deste grupo</label>
                        <input type="hidden" name="categorias[]" value="0">
                        <div class="d-flex flex-wrap gap-3 small">
                            @forelse ($todas as $cat)
                                <div class="form-check"><input class="form-check-input" type="checkbox" name="categorias[]" value="{{ $cat->id }}" id="c{{ $g->id }}-{{ $cat->id }}" @checked($cat->grupo_id === $g->id)>
                                    <label class="form-check-label" for="c{{ $g->id }}-{{ $cat->id }}">{{ $cat->nome }}@if ($cat->grupo_id && $cat->grupo_id !== $g->id) <span class="text-muted">(hoje em outro grupo)</span>@endif</label></div>
                            @empty
                                <span class="text-muted">Nenhuma categoria de despesa cadastrada.</span>
                            @endforelse
                        </div>
                    </div>
                    <div class="col-12 d-flex gap-3 align-items-center">
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="beneficio_associado" value="1" id="b{{ $g->id }}" @checked($g->beneficio_associado)><label class="form-check-label small" for="b{{ $g->id }}">É benefício ao associado</label></div>
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="ativo" value="1" id="a{{ $g->id }}" @checked($g->ativo)><label class="form-check-label small" for="a{{ $g->id }}">Ativo</label></div>
                        <button class="btn btn-sm btn-primary ms-auto">Salvar grupo</button>
                    </div>
                </form>
            </div>
        </div>
    @endforeach

    <form method="POST" action="{{ route('financeiro.grupos.store') }}" class="card card-body">@csrf
        <div class="fw-semibold mb-2">Novo grupo</div>
        <div class="row g-2 align-items-end">
            <div class="col-md-5"><input name="nome" class="form-control form-control-sm" placeholder="Ex.: Assistência jurídica aos associados" required maxlength="100"></div>
            <div class="col-md-4"><input name="descricao" class="form-control form-control-sm" placeholder="Descrição (opcional)" maxlength="255"></div>
            <div class="col-md-2 form-check ms-2"><input class="form-check-input" type="checkbox" name="beneficio_associado" value="1" id="bnovo"><label class="form-check-label small" for="bnovo">Benefício</label></div>
            <div class="col"><button class="btn btn-sm btn-primary w-100">Incluir</button></div>
        </div>
    </form>
@endsection
