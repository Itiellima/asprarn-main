@extends('layouts.main')

@section('title', 'ASPRA-RN - ' . ($tipo->exists ? 'Texto do documento' : 'Novo documento do associado'))

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <a href="{{ route('cadastros.index') }}#documentos" class="small">← Cadastros do sistema</a>
        <h3 class="mb-1 mt-2">{{ $tipo->exists ? 'Texto do documento: ' . $tipo->nome : 'Novo documento do associado' }}</h3>
        <p class="text-muted small">Escreva o texto como deve sair impresso. Onde precisar de dado do associado, use os campos abaixo: o sistema troca na hora de baixar.
            @if ($tipo->do_sistema) Este documento já tem uma tela própria; se escrever um texto aqui, ele passa a valer no lugar dela (deixe em branco para manter a tela original). @endif</p>

        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        <form method="POST" action="{{ $tipo->exists ? route('cadastros.documentos.salvarModelo', $tipo) : route('cadastros.documentos.criar') }}" class="card shadow-sm" id="form-modelo">
            @csrf
            <div class="card-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label">Nome do documento</label>
                        <input name="nome" class="form-control" value="{{ old('nome', $tipo->nome) }}" required maxlength="150"></div>
                    <div class="col-md-6"><label class="form-label">Explicação para o associado (opcional)</label>
                        <input name="descricao" class="form-control" value="{{ old('descricao', $tipo->descricao) }}" maxlength="300"></div>
                </div>
                <div class="mb-2 small">
                    <strong>Campos:</strong>
                    @foreach (\App\Models\DocumentoAssociadoTipo::CAMPOS as $campo => $explica)
                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-1 mb-1 inserir-campo" data-campo="{{ $campo }}" title="{{ $explica }}">{{ $campo }}</button>
                    @endforeach
                </div>
                @include('protocolo.partials.editor', ['nome' => 'modelo', 'permiteVazio' => (bool) $tipo->do_sistema, 'valor' => \App\Support\HtmlSeguro::limpar(old('modelo', $tipo->modelo ?? ''))])
                <div class="form-text">A assinatura da Presidência sai no fim, como nas declarações de hoje.</div>
                @unless ($tipo->exists)
                    <div class="mt-3 small">O documento novo começa <strong>disponível</strong> e <strong>só com autorização</strong>; depois ajuste na tabela de Cadastros do sistema.</div>
                @endunless
            </div>
            <div class="card-footer text-end"><button class="btn btn-primary">{{ $tipo->exists ? 'Salvar texto' : 'Criar documento' }}</button></div>
        </form>
    </div>

    <script>
        document.querySelectorAll('.inserir-campo').forEach(function (b) {
            b.addEventListener('click', function () {
                var area = document.querySelector('#form-modelo [contenteditable="true"]');
                if (!area) return;
                area.focus();
                document.execCommand('insertText', false, b.dataset.campo);
            });
        });
    </script>
@endsection
