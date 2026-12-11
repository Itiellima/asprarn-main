{{-- Modalidade: presencial (local, padrão "Sede") ou online (link da reunião) --}}
@php $modalidade = old('modalidade', $atendimento?->modalidade ?? \App\Models\Atendimento::PRESENCIAL); @endphp

<div class="mb-3">
    <span class="form-label d-block">Modalidade</span>
    @foreach (\App\Models\Atendimento::MODALIDADES as $valor => $nome)
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="modalidade" id="modalidade-{{ $valor }}" value="{{ $valor }}"
                @checked($modalidade === $valor)>
            <label class="form-check-label" for="modalidade-{{ $valor }}">{{ $nome }}</label>
        </div>
    @endforeach
</div>

<div class="mb-3" id="campo-local">
    <label for="local" class="form-label">Local</label>
    <input type="text" id="local" name="local" maxlength="255" placeholder="Sede"
        class="form-control @error('local') is-invalid @enderror" value="{{ old('local', $atendimento?->local ?? 'Sede') }}">
    @error('local') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>

<div class="mb-3" id="campo-link">
    <label for="link" class="form-label">Link da reunião <small class="text-muted">(opcional, pode ser enviado depois)</small></label>
    <input type="url" id="link" name="link" maxlength="500" placeholder="https://meet.google.com/..."
        class="form-control @error('link') is-invalid @enderror" value="{{ old('link', $atendimento?->link) }}">
    @error('link') <div class="invalid-feedback">{{ $message }}</div> @enderror
    <div class="form-text">O associado vê o link no painel.</div>
</div>

<script>
    (function () {
        const atualizar = () => {
            const online = document.getElementById('modalidade-online').checked;
            document.getElementById('campo-local').style.display = online ? 'none' : '';
            document.getElementById('campo-link').style.display = online ? '' : 'none';
        };
        document.querySelectorAll('input[name="modalidade"]').forEach((r) => r.addEventListener('change', atualizar));
        atualizar();
    })();
</script>
