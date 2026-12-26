{{-- Meus processos jurídicos (somente leitura). Vem do Jurídico: etapa e andamentos que a equipe marcou como visíveis.
     Notas internas, documentos e responsáveis não aparecem aqui. --}}
<div class="container mb-3">
    <div class="card shadow-sm border-0">
        <div class="card-header bg-primary text-white py-2">
            <strong><i class="bi bi-bank2 me-1"></i> Meus processos jurídicos</strong>
            <a href="{{ route('meus-processos.index') }}" class="btn btn-sm btn-light float-end py-0">Ver todos, com decisões e movimentações</a>
        </div>

        <div class="card-body">
            @forelse ($processos as $caso)
                <div class="@if (!$loop->last) border-bottom pb-3 mb-3 @endif">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div>
                            <div class="fw-semibold">{{ $caso->titulo }}</div>
                            <small class="text-muted">{{ $caso->numero }} · {{ $caso->tipo?->nome }}@if ($caso->numero_processo) · Processo nº {{ $caso->numero_processo }}@endif</small>
                        </div>
                        <span class="badge bg-{{ $caso->etapaCor() }}">{{ $caso->etapaDescricao() }}@if ($caso->encerrado() && $caso->resultadoDescricao()) – {{ $caso->resultadoDescricao() }}@endif</span>
                    </div>

                    @if ($caso->orgao || $caso->ultima_movimentacao)
                        <div class="small mt-1">
                            @if ($caso->orgao)<div><span class="text-muted">Onde tramita:</span> {{ $caso->orgao }}{{ $caso->instancia ? ' (' . $caso->instancia . ')' : '' }}{{ $caso->magistrado ? ' · ' . $caso->magistrado : '' }}</div>@endif
                            @if ($caso->ultima_movimentacao)<div><span class="text-muted">Última movimentação:</span> {{ $caso->ultima_movimentacao }}{{ $caso->ultima_movimentacao_em ? ' (' . $caso->ultima_movimentacao_em->format('d/m/Y') . ')' : '' }}</div>@endif
                        </div>
                    @endif
                    @if ($caso->andamentos->isNotEmpty())
                        <details class="mt-2">
                            <summary class="small">Andamentos ({{ $caso->andamentos->count() }})</summary>
                            <ul class="list-unstyled small mt-2 mb-0">
                                @foreach ($caso->andamentos as $andamento)
                                    <li class="mb-1"><span class="text-muted">{{ $andamento->created_at?->format('d/m/Y') }}</span> – {{ $andamento->descricao }}</li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </div>
            @empty
                <p class="text-muted mb-0">Você não tem processos com a ASPRA no momento.</p>
            @endforelse
        </div>
    </div>
</div>
