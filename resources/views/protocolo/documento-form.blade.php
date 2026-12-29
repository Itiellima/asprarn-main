@extends('layouts.main')

@section('title', 'ASPRA-RN - ' . ($doc ? 'Editar documento' : 'Novo documento'))

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 980px">
        <a href="{{ route('protocolo.show', $p) }}" class="small"><i class="bi bi-arrow-left"></i> Processo {{ $p->numero }}</a>
        <h3 class="mt-2 mb-3">{{ $doc ? 'Editar rascunho' : 'Novo documento' }} – {{ $tipo?->nome ?? $especie }}</h3>

        <form action="{{ $doc ? route('protocolo.documentos.update', $doc) : route('protocolo.documentos.store', $p) }}" method="POST" class="card shadow-sm">
            @csrf
            @if ($doc) @method('PUT') @endif
            <input type="hidden" name="especie" value="{{ $especie }}">
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label">Título</label>
                    <input name="titulo" class="form-control" required maxlength="200" value="{{ old('titulo', $doc?->titulo ?? ($tipo?->nome ?? '')) }}">
                </div>
                <div class="mb-3">
                    <label class="form-label">Texto</label>
                    <div class="d-flex flex-wrap gap-2 mb-2">
                        <div>@include('ia._botao', ['funcao' => 'redigir', 'rotulo' => 'Redigir com IA', 'pedeInstrucao' => true, 'alvo' => 'editor:editor_conteudo', 'lerDe' => 'editor:editor_conteudo',
                            'contextoTipo' => 'protocolo_processo', 'contextoId' => $p->id ?? $doc?->processo_id,
                            'placeholder' => 'Ex.: ofício ao Comando-Geral pedindo a publicação das promoções do interessado, citando o processo'])</div>
                        <div>@include('ia._botao', ['funcao' => 'revisar', 'rotulo' => 'Revisar o texto com IA', 'alvo' => 'editor:editor_conteudo', 'lerDe' => 'editor:editor_conteudo'])</div>
                    </div>
                    @include('protocolo.partials.editor', [
                        'nome' => 'conteudo',
                        // Rascunho antigo (texto simples) abre com as quebras de linha convertidas
                        'valor' => \App\Support\HtmlSeguro::limpar(old('conteudo', $doc ? ($doc->formato === 'html' ? $doc->conteudo : nl2br(e($doc->conteudo))) : ($modelo ?? ''))),
                    ])
                    <div class="form-text">Use a barra para negrito, listas, alinhamento e tabela. @if (!$doc && $tipo?->modelo) O texto começou pelo modelo do tipo "{{ $tipo->nome }}": troque os trechos com "..." e "___". @endif Depois de assinado, o texto não pode mais ser alterado.</div>
                </div>
                <label><input type="checkbox" name="visivel_interessado" value="1" @checked(old('visivel_interessado', $doc?->visivel_interessado))> O interessado pode ver este documento depois de assinado</label>
                @php $unTimbre = $doc?->unidade ?? ($unidadeAtual ?? null); @endphp
                <div class="mt-1">
                    <input type="hidden" name="timbre_departamento" value="0">
                    <label><input type="checkbox" name="timbre_departamento" value="1"
                        @checked(old('timbre_departamento', $doc?->timbre_departamento ?? ($unTimbre?->timbre_mostrar_departamento ?? true)))>
                        Mostrar no timbre o nome do setor{{ $unTimbre ? ' (' . ($unTimbre->timbre_departamento ?: $unTimbre->nome) . ')' : '' }}</label>
                    @if ($unTimbre)<a href="{{ route('protocolo.timbre.edit', $unTimbre) }}" class="small ms-2" target="_blank">Editar o timbre do setor</a>@endif
                </div>
            </div>
            <div class="card-footer text-end"><button class="btn btn-primary">Salvar rascunho</button></div>
        </form>
    </div>
@endsection
