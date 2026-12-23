@extends('layouts.main')
@section('title', 'Associados – Jurídico ASPRA-RN')
@section('content')
@include('juridico._nav')
<div class="container">
    <h4>Associados</h4>
    <p class="text-muted small">Consulta para o trabalho jurídico. Os dados vêm do cadastro da ASPRA e não podem ser alterados aqui.
        {{ number_format($total, 0, ',', '.') }} associados no quadro.</p>
    <form class="input-group mb-3"><input name="q" value="{{ request('q') }}" class="form-control" placeholder="Nome, nome de guerra, CPF ou matrícula" autofocus><button class="btn btn-primary">Buscar</button></form>
    @if (request('q') !== null)
        <div class="card"><div class="table-responsive"><table class="table table-hover mb-0 align-middle">
            <thead><tr><th>Nome</th><th>CPF</th><th>Graduação</th><th>Matrícula</th><th>Situação</th><th></th></tr></thead>
            <tbody>
            @forelse ($associados as $a)
                <tr><td>{{ $a->nome }}@if ($a->nome_guerra)<div class="small text-muted">{{ $a->nome_guerra }}</div>@endif</td>
                    <td class="text-nowrap">{{ $a->cpfFormatado() }}</td><td>{{ $a->graduacao }}</td><td>{{ $a->matricula }}</td><td class="small">@if ($a->desfiliado_em)<span class="badge text-bg-danger">Desfiliado</span>@else{{ $a->situacaoDescricao() }}@endif</td>
                    <td class="text-end"><a href="{{ route('juridico.associados.show', $a) }}" class="btn btn-sm btn-outline-primary">Ver ficha</a></td></tr>
            @empty
                <tr><td colspan="6" class="text-muted text-center py-3">Nenhum associado encontrado.</td></tr>
            @endforelse
            </tbody></table></div></div>
    @endif
</div>
@endsection
