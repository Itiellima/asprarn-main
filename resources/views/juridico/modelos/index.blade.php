@extends('layouts.main')
@section('title', 'Modelos de peças – Jurídico ASPRA-RN')
@section('content')
@include('juridico._nav')
<div class="container">
    <h4>Modelos de peças</h4>
    <div class="float-end">@if ($podeCadastrar)<a href="{{ route('juridico.modelos.texto.novo') }}" class="btn btn-sm btn-primary"><i class="bi bi-plus-circle"></i> Novo modelo em texto</a>@endif</div>
    <p class="text-muted small">Guarde aqui os modelos validados em Word ou escreva o modelo direto no sistema ("Novo modelo em texto"). Os modelos também servem de base para a <strong>IA redigir peças</strong> dentro do caso; o campo "Orientações para a IA" diz a ela as teses e a estrutura. Para o Word servir de <strong>papel timbrado</strong> das peças redigidas com IA, coloque num parágrafo só o campo <code>${corpo}</code>.</p>
    <p class="text-muted small">Guarde aqui os modelos validados em Word (e a versão Visual Law, se houver). Onde o dado do associado deve entrar, escreva o campo entre <code>${ }</code>, por exemplo <code>${associado.nome}</code>. Ao gerar a peça dentro de um caso, o sistema preenche os campos com os dados do cadastro, sem mexer na formatação do modelo.</p>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>Modelo</th><th>Tipo</th><th>Versão</th><th></th></tr></thead>
                <tbody>
                @forelse ($modelos as $m)
                    <tr class="{{ $m->ativo ? '' : 'text-muted' }}">
                        <td><div class="fw-semibold">{{ $m->nome }}</div><div class="small text-muted">{{ $m->descricao }}</div>
                            <div class="small">{{ $m->arquivo_word ? 'Word' : 'Texto' }} · {{ count($m->campos ?? []) }} campo(s){{ $m->arquivo_visual_law ? ' · com Visual Law' : '' }}{{ $m->instrucoes_ia ? ' · com orientações para a IA' : '' }}{{ $m->ativo ? '' : ' · desativado' }}</div></td>
                        <td class="small">{{ $m->categoriaDescricao() }}{{ $m->tipo ? ' · ' . $m->tipo->nome : '' }}</td>
                        <td>v{{ $m->versao }}</td>
                        <td class="text-end text-nowrap">
                            @if ($m->arquivo_word)<a class="btn btn-sm btn-outline-secondary" href="{{ route('juridico.modelos.baixar', [$m, 'word']) }}" title="Baixar Word"><i class="bi bi-file-earmark-word"></i></a>@endif
                            @if ($m->arquivo_visual_law)<a class="btn btn-sm btn-outline-secondary" href="{{ route('juridico.modelos.baixar', [$m, 'visual_law']) }}" title="Baixar Visual Law"><i class="bi bi-palette"></i></a>@endif
                            @if ($podeCadastrar && !$m->arquivo_word)<a class="btn btn-sm btn-outline-primary" href="{{ route('juridico.modelos.texto.edit', $m) }}" title="Editar o texto"><i class="bi bi-pencil"></i></a>
                            @elseif ($podeCadastrar)<button class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#ed{{ $m->id }}"><i class="bi bi-pencil"></i></button>@endif
                        </td>
                    </tr>
                    @if ($podeCadastrar && $m->arquivo_word)
                        <tr class="collapse" id="ed{{ $m->id }}"><td colspan="4">
                            @include('juridico.modelos._form', ['m' => $m])
                        </td></tr>
                    @endif
                @empty
                    <tr><td colspan="4" class="text-muted text-center py-3">Nenhum modelo cadastrado ainda.</td></tr>
                @endforelse
                </tbody></table></div></div>
            @if ($podeCadastrar)
                <div class="card mt-3"><div class="card-header fw-semibold">Cadastrar modelo em Word</div><div class="card-body">@include('juridico.modelos._form', ['m' => null])</div></div>
            @endif
        </div>
        <div class="col-lg-4"><div class="card"><div class="card-header fw-semibold">Campos disponíveis</div>
            <ul class="list-group list-group-flush small">
                @foreach (\App\Services\Juridico\GeradorPeca::CAMPOS as $campo => $desc)
                    <li class="list-group-item"><code>${{ '{' . $campo . '}' }}</code><div class="text-muted">{{ $desc }}</div></li>
                @endforeach
            </ul></div></div>
    </div>
</div>
@endsection
