{{--
    Meus atendimentos com advogado (do associado e dos dependentes). Mostra o assunto,
    nunca o resumo (anotação da diretoria). Some quando não há nenhum atendimento.
--}}
@php
    $proximos = $atendimentosProximos ?? collect();
    $anteriores = $atendimentosAnteriores ?? collect();
@endphp

@if ($proximos->isNotEmpty() || $anteriores->isNotEmpty())
    <div class="container mb-3">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-primary text-white py-2">
                <strong><i class="bi bi-briefcase me-1"></i> Meus atendimentos</strong>
            </div>

            <div class="card-body">
                @if ($proximos->isNotEmpty())
                    <small class="text-muted">Próximos</small>
                    @foreach ($proximos as $atendimento)
                        <div class="border rounded p-2 mb-2 border-primary">
                            <div class="d-flex justify-content-between flex-wrap gap-1">
                                <strong>{{ $atendimento->data_hora->format('d/m/Y \à\s H:i') }}</strong>
                                <span class="badge bg-primary align-self-start">Marcado</span>
                            </div>
                            <div>Advogado: {{ $atendimento->advogado?->nome }}</div>
                            @if ($atendimento->paraDependente())
                                <div>Para: {{ $atendimento->dependente_nome }}
                                    @if ($atendimento->dependente_parentesco) ({{ $atendimento->dependente_parentesco }}) @endif
                                </div>
                            @endif
                            <div>
                                @if ($atendimento->modalidade === \App\Models\Atendimento::ONLINE)
                                    <i class="bi bi-camera-video me-1"></i> Online:
                                    @if ($atendimento->link)
                                        <a href="{{ $atendimento->link }}" target="_blank" rel="noopener noreferrer">entrar na reunião</a>
                                    @else
                                        <span class="text-muted">o link será enviado pela associação</span>
                                    @endif
                                @else
                                    <i class="bi bi-building me-1"></i> Presencial: {{ $atendimento->local ?: 'Sede' }}
                                @endif
                            </div>
                            <div class="small text-muted" style="white-space: pre-line">Assunto: {{ $atendimento->assunto }}</div>
                        </div>
                    @endforeach
                @endif

                @if ($anteriores->isNotEmpty())
                    <small class="text-muted d-block {{ $proximos->isNotEmpty() ? 'mt-3' : '' }}">Anteriores</small>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <tbody>
                                @foreach ($anteriores as $atendimento)
                                    <tr>
                                        <td class="text-nowrap">{{ $atendimento->data_hora->format('d/m/Y H:i') }}</td>
                                        <td>
                                            {{ $atendimento->advogado?->nome }}
                                            @if ($atendimento->paraDependente())
                                                <br><small class="text-muted">para {{ $atendimento->dependente_nome }}</small>
                                            @endif
                                            <br><small class="text-muted">{{ \Illuminate\Support\Str::limit($atendimento->assunto, 80) }}</small>
                                        </td>
                                        <td class="text-end">
                                            @if ($atendimento->aberto())
                                                <span class="badge bg-secondary">Aguardando registro</span>
                                            @else
                                                <span class="badge bg-{{ $atendimento->statusCor() }}">{{ $atendimento->statusDescricao() }}</span>
                                            @endif
                                            @if ($atendimento->status === \App\Models\Atendimento::CANCELADO && $atendimento->motivo_cancelamento)
                                                <br><small class="text-muted">{{ \Illuminate\Support\Str::limit($atendimento->motivo_cancelamento, 80) }}</small>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endif
