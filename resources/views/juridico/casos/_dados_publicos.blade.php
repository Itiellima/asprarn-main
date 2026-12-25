{{-- Informações públicas do processo: usada no caso (equipe) e na Minha Página (associado) --}}
<dl class="row mb-2">
    @foreach (['numero_processo' => 'Processo nº', 'classe' => 'Classe', 'orgao' => 'Vara / órgão / colegiado', 'instancia' => 'Instância', 'magistrado' => 'Magistrado responsável'] as $campo => $rotulo)
        @if ($caso->{$campo})<dt class="col-sm-4 fw-normal text-muted">{{ $rotulo }}</dt><dd class="col-sm-8 mb-1">{{ $caso->{$campo} }}</dd>@endif
    @endforeach
    @if ($caso->ultima_movimentacao)
        <dt class="col-sm-4 fw-normal text-muted">Última movimentação</dt><dd class="col-sm-8 mb-1">{{ $caso->ultima_movimentacao }}@if ($caso->ultima_movimentacao_em) <span class="text-muted">({{ $caso->ultima_movimentacao_em->format('d/m/Y') }})</span>@endif</dd>
    @endif
</dl>
@php $decisoes = $caso->movimentos->where('decisao', true); @endphp
@if ($decisoes->isNotEmpty())
    <div class="fw-semibold mb-1"><i class="bi bi-hammer"></i> Decisões</div>
    <ul class="list-unstyled mb-2">
        @foreach ($decisoes->take($limite ?? 10) as $m)<li><span class="text-muted">{{ $m->data_hora?->format('d/m/Y') }}</span> – {{ $m->nome }}{{ $m->complemento ? ' (' . $m->complemento . ')' : '' }}{{ $m->orgao ? ' · ' . $m->orgao : '' }}</li>@endforeach
    </ul>
@endif
@if ($caso->movimentos->isNotEmpty())
    <details><summary>Movimentações ({{ $caso->movimentos->count() }})</summary>
        <ul class="list-unstyled mt-1 mb-0">
            @foreach ($caso->movimentos->take(40) as $m)<li class="mb-1"><span class="text-muted">{{ $m->data_hora?->format('d/m/Y') }}</span> – {{ $m->nome }}{{ $m->complemento ? ' (' . $m->complemento . ')' : '' }}</li>@endforeach
        </ul>
    </details>
@endif
