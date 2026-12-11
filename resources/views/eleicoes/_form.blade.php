{{-- Campos da eleição (criar e editar em rascunho). Espera $situacoes e, na edição, $eleicao. --}}
@php
    $eleicao = $eleicao ?? null;
    $marcadas = collect(old('situacoes', $eleicao?->situacoes->pluck('id')->all() ?? []))->map(fn ($id) => (int) $id);
@endphp

<div class="mb-3">
    <label for="titulo" class="form-label">Título</label>
    <input type="text" id="titulo" name="titulo" class="form-control @error('titulo') is-invalid @enderror"
        value="{{ old('titulo', $eleicao?->titulo) }}" placeholder="Eleição para Presidente 2027–2030" required maxlength="255">
    @error('titulo') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>

<div class="mb-3">
    <label for="cargo" class="form-label">Cargo em disputa</label>
    <input type="text" id="cargo" name="cargo" class="form-control @error('cargo') is-invalid @enderror"
        value="{{ old('cargo', $eleicao?->cargo ?? 'Presidente') }}" required maxlength="100">
    @error('cargo') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>

<div class="mb-3">
    <label for="descricao" class="form-label">Descrição / orientações ao eleitor <small class="text-muted">(opcional)</small></label>
    <textarea id="descricao" name="descricao" rows="3" maxlength="2000"
        class="form-control @error('descricao') is-invalid @enderror">{{ old('descricao', $eleicao?->descricao) }}</textarea>
    @error('descricao') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>

<div class="row">
    <div class="col-md-6 mb-3">
        <label for="inicio" class="form-label">Início da votação</label>
        <input type="datetime-local" id="inicio" name="inicio" class="form-control @error('inicio') is-invalid @enderror"
            value="{{ old('inicio', $eleicao?->inicio?->format('Y-m-d\TH:i')) }}" required>
        @error('inicio') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6 mb-3">
        <label for="fim" class="form-label">Fim da votação</label>
        <input type="datetime-local" id="fim" name="fim" class="form-control @error('fim') is-invalid @enderror"
            value="{{ old('fim', $eleicao?->fim?->format('Y-m-d\TH:i')) }}" required>
        @error('fim') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>

<div class="mb-3">
    <span class="form-label d-block">Situações que podem votar</span>
    @forelse ($situacoes as $situacao)
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="checkbox" name="situacoes[]" value="{{ $situacao->id }}"
                id="situacao-{{ $situacao->id }}" @checked($marcadas->contains($situacao->id))>
            <label class="form-check-label" for="situacao-{{ $situacao->id }}">{{ $situacao->nome }}</label>
        </div>
    @empty
        <p class="text-muted mb-0">Nenhuma situação cadastrada.</p>
    @endforelse
    @error('situacoes') <div class="text-danger small">{{ $message }}</div> @enderror
    <div class="form-text">A lista de eleitores é congelada quando a eleição for aberta.</div>
</div>
