@extends('layouts.main')

@section('title', 'ASPRA-RN - Pedidos de documentos')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <h3 class="mb-1">Pedidos de documentos dos associados</h3>
        <p class="text-muted small">Declarações pedidas pela Minha Página. Aparecem aqui os documentos que você autoriza (Presidência ou diretor responsável, conforme Cadastros do sistema). Autorizado, o associado baixa no prazo configurado.</p>

        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        <ul class="nav nav-tabs mb-3">
            @foreach (['pendente' => 'Aguardando', 'autorizado' => 'Autorizados', 'recusado' => 'Recusados'] as $s => $rotulo)
                <li class="nav-item"><a class="nav-link @if ($status === $s) active @else text-primary @endif" href="{{ route('pedidos-documentos.index', ['status' => $s]) }}">{{ $rotulo }} <span class="badge bg-secondary">{{ $contagem[$s] ?? 0 }}</span></a></li>
            @endforeach
        </ul>

        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 small">
                    <thead class="table-light"><tr><th>Associado</th><th>Documento</th><th>Finalidade</th><th>Pedido em</th><th>{{ $status === 'pendente' ? 'Decidir' : 'Decisão' }}</th></tr></thead>
                    <tbody>
                        @forelse ($pedidos as $p)
                            <tr>
                                <td><a href="{{ route('associado.show', $p->associado_id) }}">{{ $p->associado?->nome }}</a></td>
                                <td>{{ $p->tipo->nome }}</td>
                                <td>{{ $p->finalidade ?: '—' }}</td>
                                <td>{{ $p->created_at->format('d/m/Y H:i') }}</td>
                                <td>
                                    @if ($p->status === 'pendente')
                                        <form method="POST" action="{{ route('pedidos-documentos.decidir', $p) }}" class="d-flex gap-1">
                                            @csrf
                                            <input name="observacao" class="form-control form-control-sm" maxlength="500" placeholder="Observação (obrigatória ao recusar)">
                                            <button name="decisao" value="autorizar" class="btn btn-sm btn-success">Autorizar</button>
                                            <button name="decisao" value="recusar" class="btn btn-sm btn-outline-danger">Recusar</button>
                                        </form>
                                    @else
                                        {{ $p->decisor?->name }} em {{ $p->decidido_em?->format('d/m/Y H:i') }}@if ($p->observacao) · {{ $p->observacao }}@endif
                                        @if ($p->downloads) · baixado {{ $p->downloads }}x @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted text-center py-3">Nenhum pedido aqui.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-2">{{ $pedidos->links() }}</div>
    </div>
@endsection
