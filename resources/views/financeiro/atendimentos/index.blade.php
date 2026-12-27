@extends('financeiro.components.layout')

@section('financeiro-content-header')
    Atendimentos dos profissionais (para pagamento)
@endsection

@section('financeiro-content')
    <p class="text-muted small">Número de atendimentos no mês de cada profissional conveniado ou contratado (psicóloga e outros), para conferir o pagamento.
        Aparecem só números: o nome de quem foi atendido não aparece, porque o conteúdo do atendimento é privado.
        Entram aqui só as consultas e atendimentos dos profissionais; serviços de mão de obra e outros continuam nas contas a pagar.</p>
    <form method="GET" class="d-flex flex-wrap gap-2 align-items-end mb-3">
        <div><label class="form-label small mb-0">Mês</label><input type="month" name="mes" value="{{ $mes }}" class="form-control form-control-sm"></div>
        <button class="btn btn-sm btn-primary">Ver</button>
        <span class="badge {{ $prazo->isPast() ? 'text-bg-secondary' : 'text-bg-warning' }} align-self-center fs-6"><i class="bi bi-calendar-check"></i> Pagamento até {{ $prazo->format('d/m/Y') }}</span>
        <a href="{{ route('financeiro.atendimentos.exportar', ['mes' => $mes]) }}" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-spreadsheet"></i> Planilha (Excel)</a>
    </form>
    <div class="card shadow-sm">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>Empresa / profissional</th><th>Quem atendeu</th><th class="text-center">Por vídeo realizados</th><th class="text-center">Tempo por vídeo</th><th class="text-center">Por vídeo sem comparecimento</th><th class="text-center">Presenciais (guias confirmadas)</th><th class="text-center">Total</th></tr></thead>
            <tbody>
            @forelse ($linhas as $l)
                <tr><td>{{ $l['empresa'] }}</td><td class="small">{{ $l['profissional'] }}</td><td class="text-center">{{ $l['video'] }}</td><td class="text-center small">{{ $l['minutos'] }} min</td>
                    <td class="text-center">{{ $l['faltas'] }}</td><td class="text-center">{{ $l['presencial'] }}</td><td class="text-center fw-bold">{{ $l['total'] }}</td></tr>
            @empty
                <tr><td colspan="7" class="text-muted small">Nenhum atendimento neste mês.</td></tr>
            @endforelse
            </tbody>
            @if ($linhas->isNotEmpty())
                <tfoot class="table-light"><tr><th colspan="2">Total do mês</th><th class="text-center">{{ $linhas->sum('video') }}</th><th class="text-center">{{ $linhas->sum('minutos') }} min</th><th class="text-center">{{ $linhas->sum('faltas') }}</th><th class="text-center">{{ $linhas->sum('presencial') }}</th><th class="text-center">{{ $linhas->sum('total') }}</th></tr></tfoot>
            @endif
        </table></div>
    </div>
    <p class="small text-muted mt-2">Por vídeo, conta como realizado quando o atendido entrou na sala; o tempo é o tempo em que o atendido ficou no atendimento. Presencial: guias de convênio confirmadas pela empresa no mês. A exportação fica registrada na auditoria.</p>
@endsection
