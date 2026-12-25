@extends('financeiro.components.layout')

@section('financeiro-content-header')
    Categorias
@endsection

@section('financeiro-content')
    <div class="card shadow-sm mb-3 mt-3">
        <div class="card-header">
            <a href="{{ route('financeiro.categoria.create') }}" class="btn btn-sm btn-outline-primary float-start">
                Criar Categoria
            </a>
        </div>

        <div class="card-body">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Categoria</th>
                        <th>Tipo</th>
                        <th>Grupo</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($categorias as $categoria)
                        <tr>
                            <td>{{ $categoria->codigo }}</td>
                            <td>{{ $categoria->nome }}</td>
                            <td>{{ ucfirst($categoria->tipo) }}</td>
                            <td>@if ($categoria->tipo === 'despesa'){{ $categoria->grupo?->nome ?? 'Sem grupo' }}@if ($categoria->grupo?->beneficio_associado) <span class="badge text-bg-success">benefício</span>@endif @endif</td>
                            <td>
                                <a href="{{ route('financeiro.categoria.editar', $categoria->id) }}"
                                    class="btn btn-sm btn-warning">Editar</a>
                                <form method="POST" action="{{ route('financeiro.categoria.excluir', $categoria->id) }}"
                                    style="display:inline;"
                                    onclick="return confirm('Tem certeza que deseja excluir esta categoria?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger">Excluir</button>
                                </form>
                            </td>
                        </tr>
                    @empty

                        <tr>
                            <td colspan="7" class="text-center">
                                Nenhum registro encontrado.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endsection
