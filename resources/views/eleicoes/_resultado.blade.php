{{-- Resultado congelado na apuração (eleicoes.resultado). Usado pela diretoria e pelo associado. --}}
@php
    $resultado = $eleicao->resultado;
    $votantes = $resultado['votantes'];
    $pct = fn ($n, $total) => $total ? number_format($n * 100 / $total, 1, ',', '.') : '0,0';
    // Mais votado(s): em empate todos ficam destacados; o desempate é da comissão eleitoral
    $maximo = collect($resultado['candidatos'])->max('votos');
    $empate = $maximo > 0 && collect($resultado['candidatos'])->where('votos', $maximo)->count() > 1;
@endphp

<div class="card shadow-sm {{ $eleicao->anulada() ? 'border-danger' : '' }}">
    <div class="card-header {{ $eleicao->anulada() ? 'bg-danger' : 'bg-primary' }} text-white">
        Resultado · apurado em {{ $eleicao->apurada_em->format('d/m/Y \à\s H:i') }}
        @if ($eleicao->anulada()) · <strong>ANULADO</strong> @endif
    </div>
    <div class="card-body">
        @if ($eleicao->anulada())
            <div class="alert alert-danger">
                <strong>Resultado anulado</strong> em {{ $eleicao->cancelada_em->format('d/m/Y \à\s H:i') }}.
                Motivo: {{ $eleicao->motivo_cancelamento }}
            </div>
        @endif

        <div class="row text-center mb-4 g-2">
            <div class="col-4">
                <div class="fs-4 fw-bold">{{ $resultado['eleitores'] }}</div>
                <small class="text-muted">Eleitores</small>
            </div>
            <div class="col-4">
                <div class="fs-4 fw-bold">{{ $votantes }}</div>
                <small class="text-muted">Votantes ({{ $pct($votantes, $resultado['eleitores']) }}%)</small>
            </div>
            <div class="col-4">
                <div class="fs-4 fw-bold">{{ $resultado['abstencoes'] }}</div>
                <small class="text-muted">Abstenções</small>
            </div>
        </div>

        @foreach ($resultado['candidatos'] as $candidato)
            @php $largura = $votantes ? round($candidato['votos'] * 100 / $votantes, 1) : 0; @endphp
            <div class="mb-3">
                <div class="d-flex justify-content-between">
                    <strong>{{ $candidato['nome'] }}</strong>
                    <span>{{ $candidato['votos'] }} voto(s) · {{ $pct($candidato['votos'], $votantes) }}%</span>
                </div>
                <div class="progress" style="height: 14px" role="progressbar" aria-label="{{ $candidato['nome'] }}"
                    aria-valuenow="{{ $largura }}" aria-valuemin="0" aria-valuemax="100">
                    <div class="progress-bar {{ $maximo > 0 && $candidato['votos'] === $maximo ? 'bg-success' : 'bg-secondary' }}"
                        style="width: {{ $largura }}%"></div>
                </div>
            </div>
        @endforeach

        @if ($empate)
            <div class="alert alert-warning py-2">Empate entre os mais votados. O desempate segue o estatuto e a comissão eleitoral.</div>
        @endif

        <p class="small text-muted mb-0">Percentuais calculados sobre os votantes.</p>
    </div>
</div>
