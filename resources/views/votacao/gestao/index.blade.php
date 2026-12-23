@extends('layouts.main')
@section('title', 'Votações – ASPRA PM/RN')
@section('content')
@include('votacao.gestao._nav')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0">Votações</h4>
        <div class="dropdown"><button class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-plus-lg"></i> Nova votação</button>
            <ul class="dropdown-menu dropdown-menu-end">@foreach (\App\Models\Votacao\Pleito::TIPOS as $k => $v)<li><a class="dropdown-item" href="{{ route('votacao.gestao.create', ['tipo' => $k]) }}">{{ $v }}</a></li>@endforeach</ul></div>
    </div>
    <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Votação</th><th>Período</th><th>Eleitores</th><th>Situação</th></tr></thead>
        <tbody>
        @forelse ($pleitos as $p)
            <tr>
                <td><a href="{{ route('votacao.gestao.show', $p) }}" class="fw-semibold text-decoration-none">{{ $p->titulo }}</a><div class="small text-muted">{{ $p->tipoDescricao() }}</div></td>
                <td class="small text-nowrap">{{ $p->inicio->format('d/m/Y H:i') }}<br>{{ $p->fim->format('d/m/Y H:i') }}</td>
                <td class="small">{{ $p->votantes_count }} de {{ $p->eleitores_count }} votaram</td>
                <td><span class="badge text-bg-{{ $p->situacaoCor() }}">{{ $p->situacaoDescricao() }}</span></td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-center text-muted py-4">Nenhuma votação cadastrada.</td></tr>
        @endforelse
        </tbody></table></div></div>

    <div class="alert alert-light border small mt-3 mb-0">
        <i class="bi bi-info-circle"></i> Quem vota: associado de categoria <strong>efetivo</strong> (ou viúva(o) efetiva(o)), não desfiliado e, se a votação exigir, <strong>quite</strong>
        (mensalidade paga em todos os meses pedidos, pelos Pagamentos). A categoria fica na ficha do associado. Nas deliberações, votam os membros ativos da diretoria ou do conselho (menu Diretorias).
    </div>
</div>
@endsection
