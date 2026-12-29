@extends('layouts.main')

@section('title', 'ASPRA-RN - Timbre do setor')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    @include('protocolo.partials.timbre-estilo')
    <style>
        .folha-previa { width: 21cm; max-width: 100%; margin: 0 auto; background: #fff; border: 1px solid #ccc; padding: 1.3cm 2cm 1.5cm; overflow: hidden; display: flex; flex-direction: column; min-height: 9cm; }
        @media (max-width: 900px) { .folha-previa { zoom: .45; } }
    </style>
    <div class="container py-3">
        <a href="{{ route('protocolo.index') }}" class="small">&larr; Protocolo</a>
        <h3 class="mt-1">Timbre dos documentos – {{ $unidade->rotulo() }}</h3>
        <p class="small text-muted">É o cabeçalho e o rodapé dos documentos que este setor produz no Protocolo (ofícios, memorandos, portarias...). Quem é do setor pode editar. Campos vazios usam os dados gerais da ASPRA.</p>

        <form method="POST" action="{{ route('protocolo.timbre.update', $unidade) }}" class="card shadow-sm mb-3">@csrf @method('PUT')
            <div class="card-body row g-3">
                <div class="col-md-4"><label class="form-label small fw-semibold">Modelo</label>
                    <select name="timbre_brasao" class="form-select form-select-sm">
                        <option value="geral" @selected($unidade->timbre_brasao !== 'juridico')>Geral (brasão sem a balança)</option>
                        <option value="juridico" @selected($unidade->timbre_brasao === 'juridico')>Jurídico (brasão com a balança)</option>
                    </select></div>
                <div class="col-md-5"><label class="form-label small fw-semibold">Nome do departamento no cabeçalho</label>
                    <input name="timbre_departamento" class="form-control form-control-sm" maxlength="120" value="{{ old('timbre_departamento', $unidade->timbre_departamento) }}" placeholder="{{ $unidade->nome }}"></div>
                <div class="col-md-3 d-flex align-items-end"><label class="small"><input type="checkbox" name="timbre_mostrar_departamento" value="1" @checked($unidade->timbre_mostrar_departamento ?? true)> Mostrar o nome por padrão</label></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">E-mails do rodapé (até 2, separados por vírgula)</label>
                    <input name="timbre_emails" class="form-control form-control-sm" maxlength="300" value="{{ old('timbre_emails', $unidade->timbre_emails) }}" placeholder="{{ $padrao['emails'] }}"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Telefones do rodapé (até 2, separados por vírgula)</label>
                    <input name="timbre_telefones" class="form-control form-control-sm" maxlength="200" value="{{ old('timbre_telefones', $unidade->timbre_telefones) }}" placeholder="{{ $padrao['telefones'] }}"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Instagram</label>
                    <input name="timbre_instagram" class="form-control form-control-sm" maxlength="100" value="{{ old('timbre_instagram', $unidade->timbre_instagram) }}" placeholder="{{ $padrao['instagram'] }}"></div>
                <div class="col-md-6 d-flex align-items-end"><label class="small"><input type="checkbox" name="timbre_mostrar_instagram" value="1" @checked($unidade->timbre_mostrar_instagram ?? true)> Mostrar o Instagram no rodapé</label></div>
                <div class="col-12 small text-muted">O site sai sempre: {{ $padrao['site'] }}. Em cada documento, quem escreve pode mostrar ou esconder o nome do departamento.</div>
            </div>
            <div class="card-footer text-end"><button class="btn btn-primary btn-sm">Salvar timbre do setor</button></div>
        </form>

        <h6>Como fica (com o que está salvo)</h6>
        <div class="folha-previa">
            @include('protocolo.partials.timbre-cabecalho')
            <div style="flex:1;min-height:2cm;font-family:'Times New Roman';color:#999;text-align:center">texto do documento</div>
            @include('protocolo.partials.timbre-rodape')
        </div>
    </div>
@endsection
