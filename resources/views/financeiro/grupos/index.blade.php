@extends('financeiro.components.layout')

@section('financeiro-content-header')
    Grupos de despesas (plano de contas)
@endsection

@section('financeiro-content')
    <p class="text-muted small">Como na planilha da tesouraria: dê nome aos grupos, marque os que são <b>benefício ao associado</b> e diga em que grupo entra cada despesa.
        A Transparência mostra o gasto por grupo e destaca quanto foi para benefícios aos associados.</p>

    <div class="card shadow-sm mb-4">
        <div class="card-header text-white fw-semibold" style="background:#0a499c">Grupos</div>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>Nome do grupo</th><th>Descrição</th><th class="text-center">Benefício ao associado</th><th class="text-center">Ativo</th><th class="text-center">Despesas</th><th></th></tr></thead>
            <tbody>
            @foreach ($grupos as $g)
                <tr>
                    <form method="POST" action="{{ route('financeiro.grupos.update', $g) }}">@csrf @method('PUT')
                        <td><input name="nome" value="{{ $g->nome }}" class="form-control form-control-sm" required maxlength="100"></td>
                        <td><input name="descricao" value="{{ $g->descricao }}" class="form-control form-control-sm" maxlength="255"></td>
                        <td class="text-center"><input class="form-check-input" type="checkbox" name="beneficio_associado" value="1" @checked($g->beneficio_associado)></td>
                        <td class="text-center"><input class="form-check-input" type="checkbox" name="ativo" value="1" @checked($g->ativo)></td>
                        <td class="text-center">{{ $g->categorias->count() }}</td>
                        <td><button class="btn btn-sm btn-outline-primary">Salvar</button></td>
                    </form>
                </tr>
            @endforeach
            <tr class="table-light">
                <form method="POST" action="{{ route('financeiro.grupos.store') }}">@csrf
                    <td><input name="nome" class="form-control form-control-sm" placeholder="Novo grupo" required maxlength="100"></td>
                    <td><input name="descricao" class="form-control form-control-sm" placeholder="Descrição (opcional)" maxlength="255"></td>
                    <td class="text-center"><input class="form-check-input" type="checkbox" name="beneficio_associado" value="1"></td>
                    <td></td><td></td>
                    <td><button class="btn btn-sm btn-primary">Incluir</button></td>
                </form>
            </tr>
            </tbody>
        </table></div>
    </div>

    <form method="POST" action="{{ route('financeiro.grupos.classificar') }}" class="card shadow-sm" id="despesas">@csrf
        <div class="card-header fw-semibold d-flex justify-content-between align-items-center">
            <span>Despesas e seus grupos</span>
            <a href="{{ route('financeiro.categoria.create') }}" class="btn btn-sm btn-outline-primary">Nova despesa</a>
        </div>
        <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light"><tr><th style="width:7rem">Código</th><th>Nome da despesa</th><th style="width:20rem">Grupo</th></tr></thead>
            <tbody>
            @forelse ($despesas as $cat)
                <tr class="{{ $cat->grupo_id ? '' : 'table-warning' }}">
                    <td><input name="categorias[{{ $cat->id }}][codigo]" value="{{ $cat->codigo }}" class="form-control form-control-sm" maxlength="10"></td>
                    <td><input name="categorias[{{ $cat->id }}][nome]" value="{{ $cat->nome }}" class="form-control form-control-sm" required maxlength="255" title="{{ $cat->descricao }}">@if ($cat->descricao && $cat->descricao !== 'Plano de contas da tesouraria')<div class="form-text">{{ $cat->descricao }}</div>@endif</td>
                    <td><select name="categorias[{{ $cat->id }}][grupo_id]" class="form-select form-select-sm">
                        <option value="">Sem grupo ("Outras despesas")</option>
                        @foreach ($grupos as $g)<option value="{{ $g->id }}" @selected($cat->grupo_id === $g->id)>{{ $g->nome }}{{ $g->beneficio_associado ? ' ★' : '' }}</option>@endforeach
                    </select></td>
                </tr>
            @empty
                <tr><td colspan="3" class="text-muted text-center py-3">Nenhuma despesa cadastrada.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="card-footer d-flex justify-content-between align-items-center">
            <small class="text-muted">★ = benefício ao associado. Linhas em amarelo estão sem grupo.</small>
            <button class="btn btn-primary btn-sm"><i class="bi bi-check-lg"></i> Salvar despesas</button>
        </div>
    </form>
@endsection
