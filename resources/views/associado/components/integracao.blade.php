{{-- Ficha do associado no sistema unificado: processos do Jurídico, votações e atendimentos pelo WhatsApp.
     Votação: só se votou e o dia, nunca em quem (o voto é secreto e não fica ligado ao eleitor). --}}
@php
    $usuario = auth()->user();
    $servicoCasos = app(\App\Services\Juridico\CasoService::class);
    $todosCasos = $associado->casosJuridicos()->with('tipo:id,nome')->orderByDesc('jur_casos.created_at')->get();
    $idsVisiveis = $usuario->ehEquipeJuridica()
        ? $servicoCasos->visiveis($usuario)->whereIn('id', $todosCasos->pluck('id'))->pluck('id')
        : $todosCasos->where('sigiloso', false)->pluck('id');
    $casos = $todosCasos->whereIn('id', $idsVisiveis);
    $casosOcultos = $todosCasos->count() - $casos->count();
    $votacoes = $associado->eleitorVotacoes()->with('pleito')->get()->sortByDesc(fn ($e) => $e->pleito?->inicio);
    $whatsapp = app(\App\Services\Whatsapp\AtendimentoService::class);
    $conversas = $associado->conversasWhatsapp()->with('canal:id,nome', 'fila:id,nome', 'atendente:id,name')->latest('id')->limit(10)->get();
@endphp

<div class="container mb-3">
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-primary text-white py-2 d-flex justify-content-between">
                    <strong><i class="bi bi-bank2 me-1"></i> Processos jurídicos</strong>
                    @if ($usuario->ehEquipeJuridica())
                        <a href="{{ route('juridico.associados.show', $associado->id) }}" class="text-white small">ver no Jurídico</a>
                    @endif
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($casos as $caso)
                        <div class="list-group-item small">
                            <div class="d-flex justify-content-between gap-2">
                                <div>
                                    @if ($usuario->ehEquipeJuridica())
                                        <a href="{{ route('juridico.casos.show', $caso) }}" class="fw-semibold">{{ $caso->numero }}</a>
                                    @else
                                        <span class="fw-semibold">{{ $caso->numero }}</span>
                                    @endif
                                    · {{ $caso->titulo }}
                                    <div class="text-muted">{{ $caso->tipo?->nome }}@if ($caso->numero_processo) · Processo {{ $caso->numero_processo }}@endif</div>
                                </div>
                                <span class="badge bg-{{ $caso->etapaCor() }} align-self-start">{{ $caso->etapaDescricao() }}</span>
                            </div>
                        </div>
                    @empty
                        <div class="list-group-item small text-muted">Nenhum processo no Jurídico.</div>
                    @endforelse
                    @if ($casosOcultos > 0)
                        <div class="list-group-item small text-muted"><i class="bi bi-lock"></i> Mais {{ $casosOcultos }} caso(s) sigiloso(s), visível(is) só aos responsáveis e à presidência.</div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm border-0 mb-3">
                <div class="card-header bg-primary text-white py-2"><strong><i class="bi bi-check2-square me-1"></i> Votações</strong></div>
                <div class="list-group list-group-flush">
                    @forelse ($votacoes as $e)
                        @continue(!$e->pleito)
                        <div class="list-group-item small d-flex justify-content-between gap-2">
                            <div>
                                {{ $e->pleito->titulo }}
                                <div class="text-muted">{{ $e->pleito->inicio?->format('d/m/Y') }} a {{ $e->pleito->fim?->format('d/m/Y') }} · {{ $e->pleito->situacaoDescricao() }}</div>
                            </div>
                            @if ($e->votou_em)
                                <span class="badge bg-success align-self-start">Votou em {{ $e->votou_em->format('d/m/Y') }}</span>
                            @else
                                <span class="badge bg-light text-dark border align-self-start">Não votou</span>
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item small text-muted">Não consta em nenhuma folha de votação.</div>
                    @endforelse
                    <div class="list-group-item small text-muted"><i class="bi bi-shield-lock"></i> O sistema mostra só se votou. Em quem votou é secreto.</div>
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white py-2"><strong><i class="bi bi-whatsapp me-1"></i> Atendimentos pelo WhatsApp</strong></div>
                <div class="list-group list-group-flush">
                    @forelse ($conversas as $conv)
                        <div class="list-group-item small d-flex justify-content-between gap-2">
                            <div>
                                @if ($whatsapp->podeVer($usuario, $conv))
                                    <a href="{{ route('atendimento.show', $conv) }}" class="fw-semibold">{{ $conv->numero }}</a>
                                @else
                                    <span class="fw-semibold">{{ $conv->numero }}</span>
                                @endif
                                · {{ $conv->created_at->format('d/m/Y') }}
                                <div class="text-muted">número {{ $conv->canal?->nome }} · {{ $conv->fila?->nome ?? 'sem setor' }}@if ($conv->atendente) · {{ $conv->atendente->name }}@endif</div>
                            </div>
                            <span class="badge bg-{{ $conv->statusCor() }} align-self-start">{{ $conv->statusDescricao() }}</span>
                        </div>
                    @empty
                        <div class="list-group-item small text-muted">Nenhum atendimento pelo WhatsApp.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
