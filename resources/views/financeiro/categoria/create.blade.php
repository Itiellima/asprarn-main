@extends('financeiro.components.layout')

@section('financeiro-content')
    <form method="POST" action="{{ $categoria->exists ? route('financeiro.categoria.update', $categoria->id) : route('financeiro.categoria.criar') }}">
        <div class="body">
            @csrf
            @if ($categoria->exists)
                @method('PUT')
            @else
                @method('POST')
            @endif

            <div class="mb-3">
                <label class="form-label">Código no plano de contas <span class="text-muted">(opcional, ex.: 3.4)</span></label>
                <input type="text" class="form-control" name="codigo" maxlength="10" value="{{ old('codigo', $categoria->codigo ?? '') }}" style="max-width:10rem">
            </div>
            <div class="mb-3">
                <label for="categoria" class="form-label">Nome da Categoria</label>
                <input type="text" class="form-control" name="nome" id="categoria" placeholder="Ex: Salário"
                    value="{{ old('nome', $categoria->nome ?? '') }}">
            </div>
            <div class="mb-3">
                <label for="tipo" class="form-label">Tipo</label>
                <select class="form-select" name="tipo" id="tipo">
                    <option value="">Selecione o tipo</option>
                    <option value="receita" @selected(old('tipo', $categoria->tipo ?? '') === 'receita')>Receita</option>
                    <option value="despesa" @selected(old('tipo', $categoria->tipo ?? '') === 'despesa')>Despesa</option>
                    <option value="transferencia" @selected(old('tipo', $categoria->tipo ?? '') === 'transferencia')>Transferência</option>
                </select>
            </div>
            <div class="mb-3" id="campo-grupo">
                <label class="form-label">Grupo da despesa</label>
                <select class="form-select" name="grupo_id">
                    <option value="">Sem grupo (aparece como "Outras despesas")</option>
                    @foreach ($grupos ?? [] as $g)
                        <option value="{{ $g->id }}" @selected(old('grupo_id', $categoria->grupo_id) == $g->id)>{{ $g->nome }}{{ $g->beneficio_associado ? ' – benefício ao associado' : '' }}</option>
                    @endforeach
                </select>
                <div class="form-text">Só para despesas. Os grupos são editados em <a href="{{ route('financeiro.grupos.index') }}">Financeiro → Grupos de despesas</a>.
                    A Transparência mostra o gasto por grupo e destaca o que é benefício ao associado.</div>
            </div>
        </div>
        <div class="footer">
            <a href="{{ route('financeiro.categoria.index') }}" class="btn btn-warning">Voltar</a>
            <button type="submit" class="btn btn-primary">Salvar</button>
        </div>
    </form>
@endsection
