@extends('layouts.main')
@section('title', 'Abrir caso – Jurídico ASPRA-RN')
@section('content')
@include('juridico._nav')
<div class="container" style="max-width:900px">
    <h4 class="mb-3">Abrir caso</h4>
    <form method="POST" action="{{ route('juridico.casos.store') }}" class="card"><div class="card-body">
        @csrf
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Tipo de caso</label>
                <select name="tipo_id" id="tipo" class="form-select" required>
                    <option value="">Escolha…</option>
                    @foreach ($tipos->groupBy('categoria') as $cat => $lista)
                        <optgroup label="{{ \App\Models\Juridico\TipoCaso::CATEGORIAS[$cat] ?? $cat }}">
                            @foreach ($lista as $t)<option value="{{ $t->id }}" data-categoria="{{ $t->categoria }}" @selected(old('tipo_id', $pai ? $tipos->firstWhere('categoria', 'execucao')?->id : null) == $t->id)>{{ $t->nome }}</option>@endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6" id="campoPai">
                <label class="form-label">Ação coletiva de origem</label>
                <select name="caso_pai_id" class="form-select">
                    <option value="">—</option>
                    @foreach ($coletivas as $c)<option value="{{ $c->id }}" @selected(old('caso_pai_id', $pai?->id) == $c->id)>{{ $c->numero }} · {{ $c->titulo }}{{ $c->numero_processo ? ' (' . $c->numero_processo . ')' : '' }}</option>@endforeach
                </select>
                <div class="form-text">Obrigatório para execução individual de ação coletiva.</div>
            </div>
            <div class="col-12">
                <label class="form-label">Título</label>
                <input name="titulo" value="{{ old('titulo', $associado ? '' : '') }}" class="form-control" required maxlength="250" placeholder="Ex.: Execução da ACP de promoções – retroação de Cabo">
            </div>
            <div class="col-12">
                <label class="form-label">CPF dos associados</label>
                <textarea name="cpfs" rows="3" class="form-control" placeholder="Um ou mais CPFs, separados por linha, vírgula ou espaço">{{ old('cpfs', $associado?->cpf) }}</textarea>
                @if ($associado)<div class="form-text">Associado: {{ $associado->nome }}</div>@endif
                <div class="form-text">Em ação coletiva, pode deixar em branco e vincular os substituídos depois.</div>
            </div>
            <div class="col-md-4"><label class="form-label">Nº do processo (se já existir)</label><input name="numero_processo" value="{{ old('numero_processo') }}" class="form-control" placeholder="0000000-00.0000.8.20.0000"></div>
            <div class="col-md-4"><label class="form-label">Órgão / vara</label><input name="orgao" value="{{ old('orgao') }}" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Protocolo ASPRA</label><input name="protocolo_aspra" value="{{ old('protocolo_aspra') }}" class="form-control" placeholder="Se veio de requerimento"></div>
            <div class="col-12">
                <label class="form-label">Responsáveis</label>
                <select name="responsaveis[]" class="form-select" multiple size="5">
                    @foreach ($equipe as $u)<option value="{{ $u->id }}" @selected(in_array($u->id, old('responsaveis', [auth()->id()])))>{{ $u->name }}</option>@endforeach
                </select>
                <div class="form-text">Ctrl + clique para escolher mais de um.</div>
            </div>
            <div class="col-12"><label class="form-label">Resumo</label><textarea name="resumo" rows="4" class="form-control">{{ old('resumo') }}</textarea></div>
            <div class="col-12"><div class="form-check"><input type="checkbox" name="sigiloso" value="1" class="form-check-input" id="sig" @checked(old('sigiloso'))>
                <label for="sig" class="form-check-label">Caso sigiloso (só os responsáveis, o presidente e o administrador veem)</label></div></div>
        </div>
    </div>
    <div class="card-footer text-end"><a href="{{ route('juridico.casos.index') }}" class="btn btn-link">Voltar</a><button class="btn btn-primary">Abrir caso</button></div>
    </form>
</div>
@push('scripts')
<script>
    const tipo = document.getElementById('tipo'), pai = document.getElementById('campoPai');
    const ver = () => pai.style.display = tipo.selectedOptions[0]?.dataset.categoria === 'execucao' ? '' : 'none';
    tipo.addEventListener('change', ver); ver();
</script>
@endpush
@endsection
