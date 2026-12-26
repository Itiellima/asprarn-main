{{-- Campos do advogado (cadastro e edição). Só o nome é obrigatório. --}}
@php $advogado = $advogado ?? null; @endphp

<div class="row g-2">
    <div class="col-md-6">
        <label for="nome" class="form-label">Nome</label>
        <input type="text" id="nome" name="nome" required maxlength="255"
            class="form-control @error('nome') is-invalid @enderror" value="{{ old('nome', $advogado?->nome) }}">
        @error('nome') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="oab" class="form-label">OAB <small class="text-muted">(opcional)</small></label>
        <input type="text" id="oab" name="oab" maxlength="30" placeholder="RN 12345"
            class="form-control @error('oab') is-invalid @enderror" value="{{ old('oab', $advogado?->oab) }}">
        @error('oab') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="telefone" class="form-label">Telefone <small class="text-muted">(opcional)</small></label>
        <input type="text" id="telefone" name="telefone" maxlength="20"
            class="form-control @error('telefone') is-invalid @enderror" value="{{ old('telefone', $advogado?->telefone) }}">
        @error('telefone') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="email" class="form-label">E-mail <small class="text-muted">(opcional)</small></label>
        <input type="email" id="email" name="email" maxlength="255"
            class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $advogado?->email) }}">
        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <label for="user_id" class="form-label">Usuário no sistema <small class="text-muted">(para ser responsável pelos casos do Jurídico)</small></label>
        <select id="user_id" name="user_id" class="form-select">
            <option value="">— sem usuário —</option>
            @foreach (\App\Models\User::role('advogado')->orderBy('name')->get(['id', 'name', 'oab', 'oab_uf']) as $u)
                <option value="{{ $u->id }}" @selected((int) old('user_id', $advogado?->user_id) === $u->id)>{{ $u->name }}@if ($u->oab) – OAB/{{ $u->oab_uf }} {{ $u->oab }}@endif</option>
            @endforeach
        </select>
    </div>
    <div class="col-12">
        <div class="form-check">
            <input type="checkbox" class="form-check-input" id="ativo" name="ativo" value="1"
                @checked(old('ativo', $advogado?->ativo ?? true))>
            <label class="form-check-label" for="ativo">Ativo (aparece para novas marcações)</label>
        </div>
    </div>
</div>
