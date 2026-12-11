{{-- Aviso de conflito de horário (AtendimentoController::voltarComErro) com a opção de marcar mesmo assim --}}
@if (session('conflitos'))
    <div class="alert alert-warning">
        <strong><i class="bi bi-exclamation-triangle me-1"></i> Conflito de horário.</strong>
        Este advogado já tem atendimento a menos de {{ \App\Models\Atendimento::DURACAO_MINUTOS }} minutos:
        <ul class="mb-2">
            @foreach (session('conflitos') as $conflito)
                <li>{{ $conflito }}</li>
            @endforeach
        </ul>
        <div class="form-check">
            <input type="checkbox" class="form-check-input" name="confirmar_conflito" value="1" id="confirmar-conflito-{{ $id ?? 'form' }}">
            <label class="form-check-label" for="confirmar-conflito-{{ $id ?? 'form' }}">
                Marcar mesmo assim (o advogado confirmou que consegue atender)
            </label>
        </div>
    </div>
@endif
