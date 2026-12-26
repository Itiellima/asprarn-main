@extends('layouts.main')

@section('title', 'ASPRA-RN - Novo requerimento')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 820px">
        <a href="{{ route('meus-protocolos.index') }}" class="small"><i class="bi bi-arrow-left"></i> Meus protocolos</a>
        <h3 class="mt-2 mb-3">Novo requerimento</h3>

        <form action="{{ route('meus-protocolos.store') }}" method="POST" enctype="multipart/form-data" class="card shadow-sm">
            @csrf
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label">Tipo de pedido</label>
                    <select name="tipo_id" class="form-select" required>
                        @foreach ($tipos as $t)<option value="{{ $t->id }}" @selected(old('tipo_id') == $t->id)>{{ $t->nome }}</option>@endforeach
                    </select>
                </div>
                @include('protocolo.partials.campos', ['tipos' => $tipos])
                <div class="mb-3">
                    <label class="form-label">Assunto</label>
                    <input name="assunto" class="form-control" required maxlength="250" value="{{ old('assunto') }}" placeholder="Resumo em uma linha">
                </div>
                <div class="mb-3">
                    <label class="form-label">Seu pedido</label>
                    <textarea name="texto" rows="8" class="form-control" required>{{ old('texto') }}</textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">Documentos <small class="text-muted">(PDF, JPG ou PNG; até 10 MB cada e 20 MB no total)</small></label>
                    <input type="file" name="anexos[]" multiple accept="application/pdf,image/jpeg,image/png" class="form-control">
                </div>
                <div class="mb-1">
                    <label class="form-label">Sua senha do sistema, para assinar o requerimento</label>
                    <input type="password" name="senha" class="form-control" required autocomplete="current-password" style="max-width: 280px">
                </div>
            </div>
            <div class="card-footer text-end"><button class="btn btn-primary">Protocolar</button></div>
        </form>
    </div>
@endsection
