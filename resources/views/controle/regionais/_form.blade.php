{{-- Campos da regional (cadastro e edição) --}}
<div class="mb-2">
    <label class="form-label">Nome *</label>
    <input type="text" name="nome" class="form-control @error('nome') is-invalid @enderror" required maxlength="255"
        value="{{ old('nome', $regional->nome ?? '') }}" placeholder="Ex.: Regional Pau dos Ferros">
    @error('nome') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
<div class="row g-2 mb-2">
    <div class="col-4">
        <label class="form-label">Sigla</label>
        <input type="text" name="sigla" class="form-control" maxlength="20" value="{{ old('sigla', $regional->sigla ?? '') }}">
    </div>
    <div class="col-8">
        <label class="form-label">Cidade</label>
        <input type="text" name="cidade" class="form-control" maxlength="255" value="{{ old('cidade', $regional->cidade ?? '') }}">
    </div>
</div>
<div class="row g-2 mb-2">
    <div class="col-6">
        <label class="form-label">Data de abertura</label>
        <input type="date" name="data_abertura" class="form-control"
            value="{{ old('data_abertura', isset($regional) ? $regional->data_abertura?->format('Y-m-d') : '') }}">
    </div>
    <div class="col-6">
        <label class="form-label">Telefone</label>
        <input type="text" name="telefone" class="form-control" maxlength="20" value="{{ old('telefone', $regional->telefone ?? '') }}">
    </div>
</div>
<div class="mb-2">
    <label class="form-label">E-mail</label>
    <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" maxlength="255"
        value="{{ old('email', $regional->email ?? '') }}">
    @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
@unless (isset($regional) && $regional->matriz)
    <div class="form-check mb-3">
        <input type="hidden" name="ativo" value="0">
        <input type="checkbox" name="ativo" value="1" id="ativo" class="form-check-input"
            @checked(old('ativo', isset($regional) ? $regional->ativo : true))>
        <label for="ativo" class="form-check-label">Ativa</label>
    </div>
@endunless
