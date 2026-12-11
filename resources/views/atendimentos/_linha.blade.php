{{-- Uma linha da agenda. Não mostra o assunto inteiro nem o resumo (dados jurídicos ficam na tela do atendimento). --}}
<tr>
    <td class="text-nowrap">
        <strong>{{ $atendimento->data_hora->format('d/m/Y') }}</strong><br>
        {{ $atendimento->data_hora->format('H:i') }}
    </td>
    <td>
        {{ $atendimento->paraDependente() ? $atendimento->dependente_nome : $atendimento->associado?->nome }}
        @if ($atendimento->paraDependente())
            <br><small class="text-muted">dependente de {{ $atendimento->associado?->nome }}</small>
        @endif
    </td>
    <td>{{ $atendimento->advogado?->nome }}</td>
    <td>
        @if ($atendimento->modalidade === \App\Models\Atendimento::ONLINE)
            <i class="bi bi-camera-video me-1" title="Online"></i> Online
        @else
            <i class="bi bi-building me-1" title="Presencial"></i> {{ $atendimento->local ?: 'Presencial' }}
        @endif
    </td>
    <td>
        <span class="badge bg-{{ $atendimento->statusCor() }}">
            {{ $atendimento->atrasado() ? 'Pendente de fechar' : $atendimento->statusDescricao() }}
        </span>
    </td>
    <td class="text-end">
        <a href="{{ route('atendimentos.show', $atendimento) }}" class="btn btn-sm btn-outline-primary">Abrir</a>
    </td>
</tr>
