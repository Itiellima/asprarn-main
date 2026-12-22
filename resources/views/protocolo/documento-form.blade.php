@extends('layouts.main')

@section('title', 'ASPRA-RN - ' . ($doc ? 'Editar documento' : 'Novo documento'))

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 900px">
        <a href="{{ route('protocolo.show', $p) }}" class="small"><i class="bi bi-arrow-left"></i> Processo {{ $p->numero }}</a>
        <h3 class="mt-2 mb-3">{{ $doc ? 'Editar rascunho' : 'Novo documento' }} – {{ \App\Models\ProtocoloDocumento::ESPECIES_INTERNAS[$especie] ?? $especie }}</h3>

        <form action="{{ $doc ? route('protocolo.documentos.update', $doc) : route('protocolo.documentos.store', $p) }}" method="POST" class="card shadow-sm">
            @csrf
            @if ($doc) @method('PUT') @endif
            <input type="hidden" name="especie" value="{{ $especie }}">
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label">Título</label>
                    <input name="titulo" class="form-control" required maxlength="200" value="{{ old('titulo', $doc?->titulo ?? (\App\Models\ProtocoloDocumento::ESPECIES_INTERNAS[$especie] ?? '')) }}">
                </div>
                <div class="mb-3">
                    <label class="form-label">Texto</label>
                    <textarea name="conteudo" rows="16" class="form-control" required style="font-family: inherit">{{ old('conteudo', $doc?->conteudo) }}</textarea>
                    <div class="form-text">As quebras de linha são mantidas. Depois de assinado, o texto não pode mais ser alterado.</div>
                </div>
                <label><input type="checkbox" name="visivel_interessado" value="1" @checked(old('visivel_interessado', $doc?->visivel_interessado))> O interessado pode ver este documento depois de assinado</label>
            </div>
            <div class="card-footer text-end"><button class="btn btn-primary">Salvar rascunho</button></div>
        </form>
    </div>
@endsection
