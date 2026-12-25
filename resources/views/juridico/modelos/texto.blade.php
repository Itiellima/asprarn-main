@extends('layouts.main')
@section('title', ($m->exists ? 'Modelo em texto' : 'Novo modelo em texto') . ' – Jurídico ASPRA-RN')
@section('content')
@include('juridico._nav')
<div class="container">
    <a href="{{ route('juridico.modelos.index') }}" class="small">← Modelos de peças</a>
    <h4 class="mt-2">{{ $m->exists ? 'Modelo: ' . $m->nome . ' (v' . $m->versao . ')' : 'Novo modelo em texto' }}</h4>
    <p class="text-muted small">Escreva o modelo como deve sair. Onde entra dado do associado, do caso ou do advogado, use os campos da lista (ex.: <code>${associado.nome}</code>). O modelo serve para gerar a peça direto (o sistema preenche os campos) e de base para a IA.</p>
    @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <div class="row g-3">
        <div class="col-lg-9">
            <form method="POST" action="{{ $m->exists ? route('juridico.modelos.texto.update', $m) : route('juridico.modelos.texto.store') }}" class="card card-body" id="form-modelo-texto">@csrf @if ($m->exists) @method('PUT') @endif
                <div class="row g-2 mb-2">
                    <div class="col-md-6"><label class="form-label small">Nome</label><input name="nome" value="{{ old('nome', $m->nome) }}" class="form-control" required maxlength="200"></div>
                    <div class="col-md-3"><label class="form-label small">Categoria</label><select name="categoria" class="form-select">@foreach (\App\Models\Juridico\Modelo::CATEGORIAS as $k => $v)<option value="{{ $k }}" @selected(old('categoria', $m->categoria) === $k)>{{ $v }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label small">Tipo de caso</label><select name="tipo_id" class="form-select"><option value="">Qualquer</option>@foreach ($tipos as $t)<option value="{{ $t->id }}" @selected(old('tipo_id', $m->tipo_id) == $t->id)>{{ $t->nome }}</option>@endforeach</select></div>
                    <div class="col-12"><label class="form-label small">Descrição</label><input name="descricao" value="{{ old('descricao', $m->descricao) }}" class="form-control" maxlength="2000"></div>
                    <div class="col-12"><label class="form-label small">Orientações para a IA (teses, estrutura, pedidos de praxe, o que evitar)</label><textarea name="instrucoes_ia" rows="3" class="form-control" maxlength="6000">{{ old('instrucoes_ia', $m->instrucoes_ia) }}</textarea></div>
                </div>
                @include('protocolo.partials.editor', ['nome' => 'conteudo_html', 'permiteVazio' => true, 'valor' => \App\Support\HtmlSeguro::limpar(old('conteudo_html', $m->conteudo_html ?? ''))])
                <div class="d-flex justify-content-between mt-2">
                    <div class="form-check"><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" class="form-check-input" id="ativo" @checked($m->ativo ?? true)><label class="form-check-label small" for="ativo">Ativo</label></div>
                    <button class="btn btn-primary">Salvar modelo</button>
                </div>
            </form>
        </div>
        <div class="col-lg-3"><div class="card"><div class="card-header fw-semibold small">Campos (clique para inserir)</div>
            <div class="card-body p-2" style="max-height: 70vh; overflow: auto">
                @foreach (\App\Services\Juridico\GeradorPeca::CAMPOS as $campo => $desc)
                    <button type="button" class="btn btn-sm btn-outline-primary w-100 text-start mb-1 py-0 inserir-campo" data-campo="{{ '${' . $campo . '}' }}" title="{{ $desc }}"><code class="small">{{ '${' . $campo . '}' }}</code><div class="small text-muted">{{ $desc }}</div></button>
                @endforeach
            </div></div></div>
    </div>
</div>
<script>
    document.querySelectorAll('.inserir-campo').forEach(b => b.addEventListener('click', () => {
        const area = document.getElementById('editor_conteudo_html'); area.focus(); document.execCommand('insertText', false, b.dataset.campo);
    }));
</script>
@endsection
