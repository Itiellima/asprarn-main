{{-- Eleições em que o usuário logado é eleitor (DashboardController::eleicoesDoUsuario). Não mostra em quem votou. --}}
@foreach ($eleicoes ?? [] as $eleicao)
    @php
        $eleitor = $eleicao->eleitores->first();
        $votou = $eleitor?->votou_em;
    @endphp

    <div class="container mb-3">
        <div class="card shadow-sm {{ $eleicao->recebendoVotos() && !$votou ? 'border-warning border-2' : 'border-0' }}">
            <div class="card-body d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
                <div>
                    <h5 class="mb-1">
                        <i class="fa-solid fa-check-to-slot me-1 text-primary"></i>
                        {{ $eleicao->titulo }}
                    </h5>

                    @if ($eleicao->cancelada())
                        <span class="text-danger">
                            <i class="fa-solid fa-ban me-1"></i>
                            Eleição {{ $eleicao->anulada() ? 'anulada' : 'cancelada' }}: {{ \Illuminate\Support\Str::limit($eleicao->motivo_cancelamento, 140) }}
                        </span>
                    @elseif ($eleicao->apurada())
                        <span class="text-muted">Resultado disponível.</span>
                    @elseif ($votou)
                        <span class="text-success">
                            <i class="fa-solid fa-circle-check me-1"></i>
                            Você votou em {{ $votou->format('d/m/Y \à\s H:i') }}.
                        </span>
                        <span class="text-muted d-block small">O resultado sai depois de {{ $eleicao->fim->format('d/m/Y \à\s H:i') }}.</span>
                    @elseif ($eleicao->recebendoVotos())
                        <span class="text-muted">Votação aberta até {{ $eleicao->fim->format('d/m/Y \à\s H:i') }}.</span>
                    @else
                        <span class="text-muted">{{ $eleicao->situacaoDescricao() }}.</span>
                    @endif
                </div>

                <div>
                    @if ($eleicao->recebendoVotos() && !$votou)
                        <a href="{{ route('votacao.show', $eleicao) }}" class="btn btn-warning fw-bold">Votar</a>
                    @else
                        <a href="{{ route('votacao.show', $eleicao) }}" class="btn btn-outline-primary">
                            {{ $eleicao->apurada() ? 'Ver resultado' : 'Detalhes' }}
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endforeach
