{{-- Cancelamento (aberta) ou anulação (apurada). Motivo obrigatório e senha. Nada é apagado. --}}
@php $anular = $eleicao->apurada(); @endphp

<div class="card shadow-sm border-danger mt-4">
    <div class="card-header bg-danger-subtle text-danger-emphasis">
        <a class="text-reset text-decoration-none d-block" data-bs-toggle="collapse" href="#cancelar-eleicao"
            role="button" aria-expanded="{{ $errors->has('motivo') || $errors->has('password') ? 'true' : 'false' }}">
            <i class="fa-solid fa-ban me-1"></i> {{ $anular ? 'Anular eleição' : 'Cancelar eleição' }}
        </a>
    </div>
    <div class="collapse {{ $errors->has('motivo') || $errors->has('password') ? 'show' : '' }}" id="cancelar-eleicao">
        <div class="card-body">
            <p class="small mb-3">
                @if ($anular)
                    O resultado continua guardado, mas passa a aparecer como <strong>ANULADO</strong>, com o motivo.
                @else
                    A eleição para de receber votos na hora. <strong>Os votos nunca serão contados nem mostrados.</strong>
                @endif
                Nada é apagado: a lista de eleitores, a urna e o registro de ações ficam guardados.
                Para corrigir um erro, cancele e crie uma nova eleição.
            </p>

            <form method="POST" action="{{ route('eleicoes.cancelar', $eleicao) }}"
                onsubmit="return confirm(@js($anular ? 'Anular esta eleição? Não pode ser desfeito.' : 'Cancelar esta eleição? Não pode ser desfeito.'))">
                @csrf
                <div class="mb-2">
                    <label for="motivo" class="form-label">Motivo</label>
                    <textarea id="motivo" name="motivo" rows="3" required minlength="10" maxlength="1000"
                        class="form-control @error('motivo') is-invalid @enderror"
                        placeholder="Ex.: eleição aberta com a data de fim errada.">{{ old('motivo') }}</textarea>
                    @error('motivo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-text">O motivo aparece para os eleitores e na ata.</div>
                </div>
                <div class="mb-3">
                    <label for="senha-cancelamento" class="form-label">Sua senha</label>
                    <input type="password" id="senha-cancelamento" name="password" required autocomplete="current-password"
                        class="form-control @error('password') is-invalid @enderror">
                    @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <button class="btn btn-danger">{{ $anular ? 'Anular eleição' : 'Cancelar eleição' }}</button>
            </form>
        </div>
    </div>
</div>
