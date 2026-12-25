@extends('layouts.main')

@section('title', 'ASPRA-RN - Abrir processo')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 820px">
        <a href="{{ route('protocolo.index') }}" class="small"><i class="bi bi-arrow-left"></i> Protocolo</a>
        <h3 class="mt-2 mb-1">Abrir processo</h3>
        <p class="text-muted small">O processo nasce no setor <strong>{{ $unidade->rotulo() }}</strong>. Depois de aberto, inclua os documentos e envie a quem precisa decidir.</p>

        <form action="{{ route('protocolo.store') }}" method="POST" class="card shadow-sm">
            @csrf
            <div class="card-body row g-3">
                <div class="col-md-6">
                    <label class="form-label">Tipo de processo</label>
                    <select name="tipo_id" class="form-select" required>
                        @foreach ($tipos as $t)
                            <option value="{{ $t->id }}" data-nivel="{{ $t->nivel_acesso_padrao }}" @selected(old('tipo_id') == $t->id)>{{ $t->nome }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Nível de acesso</label>
                    <select name="nivel_acesso" class="form-select">
                        @foreach (\App\Models\ProtocoloProcesso::NIVEIS as $chave => [$rotulo, $explica])
                            <option value="{{ $chave }}" @selected(old('nivel_acesso', 'restrito') === $chave)>{{ $rotulo }} – {{ $explica }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">Assunto</label>
                    <input name="assunto" class="form-control" required maxlength="250" value="{{ old('assunto') }}">
                </div>
                <div class="col-12">
                    <label class="form-label">Especificação <small class="text-muted">(opcional)</small></label>
                    <textarea name="especificacao" rows="3" class="form-control" maxlength="3000">{{ old('especificacao') }}</textarea>
                </div>
                <div class="col-md-5">
                    <label class="form-label">CPF do associado interessado</label>
                    <input name="cpf_interessado" class="form-control" value="{{ old('cpf_interessado') }}" placeholder="Só números">
                    <div class="form-text">Com o CPF, o associado acompanha o processo pela área dele.</div>
                </div>
                <div class="col-md-7">
                    <label class="form-label">ou nome do interessado (se não for associado)</label>
                    <input name="interessado_nome" class="form-control" value="{{ old('interessado_nome') }}" maxlength="200">
                </div>
                <div class="col-12">@include('protocolo.partials.campos', ['tipos' => $tipos])</div>
            </div>
            <div class="card-footer text-end"><button class="btn btn-primary">Abrir processo</button></div>
        </form>
    </div>
@endsection
