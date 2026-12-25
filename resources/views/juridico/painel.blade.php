@extends('layouts.main')
@section('title', 'Painel – Jurídico ASPRA-RN')
@section('content')
@include('juridico._nav')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0">Painel do jurídico</h4>
        <a href="{{ route('juridico.casos.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Abrir caso</a>
    </div>

    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3"><div class="card text-center h-100"><div class="card-body">
            <div class="display-6 fw-semibold">{{ $totalAbertos }}</div><div class="small text-muted">casos em andamento</div></div></div></div>
        @foreach (\App\Models\Juridico\TipoCaso::CATEGORIAS as $cat => $nome)
            @continue($cat === 'coletiva' && !($porCategoria[$cat] ?? 0))
            <div class="col-6 col-md-3"><a class="text-decoration-none" href="{{ route('juridico.casos.index', ['categoria' => $cat]) }}"><div class="card text-center h-100"><div class="card-body">
                <div class="fs-3 fw-semibold text-dark">{{ $porCategoria[$cat] ?? 0 }}</div><div class="small text-muted">{{ $nome }}</div></div></div></a></div>
        @endforeach
    </div>

    <div class="card mb-3"><div class="card-body">
        <div class="small text-muted mb-2">Casos por etapa</div>
        <div class="d-flex flex-wrap gap-2">
            @foreach (\App\Models\Juridico\Caso::ETAPAS as $etapa => [$nome, $cor, $icone])
                <a href="{{ route('juridico.casos.index', ['etapa' => $etapa]) }}" class="btn btn-sm btn-outline-{{ $cor }}"><i class="bi {{ $icone }}"></i> {{ $nome }} <span class="badge text-bg-{{ $cor }}">{{ $porEtapa[$etapa] ?? 0 }}</span></a>
            @endforeach
        </div>
    </div></div>

    @if ($coordenacao)
        <div class="card mb-3 border-primary"><div class="card-header fw-semibold text-white" style="background:#0a499c">
            <i class="bi bi-diagram-3"></i> Coordenação: casos sem responsável ({{ $semResponsavel->count() }})
            <a href="{{ route('juridico.equipe.index') }}" class="btn btn-sm btn-light float-end py-0"><i class="bi bi-people"></i> Equipe</a></div>
            <ul class="list-group list-group-flush">
                @forelse ($semResponsavel as $c)
                    <a class="list-group-item list-group-item-action" href="{{ route('juridico.casos.show', $c) }}#distribuir">
                        <span class="btn btn-sm btn-outline-primary float-end py-0">Distribuir</span>
                        <div class="fw-semibold">{{ $c->numero }} · {{ $c->titulo }}</div>
                        <div class="small text-muted">{{ $c->tipo?->nome }}{{ $c->sigiloso ? ' · sigiloso' : '' }}</div>
                    </a>
                @empty
                    <li class="list-group-item text-muted">Todos os casos em andamento têm responsável.</li>
                @endforelse
            </ul>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card h-100"><div class="card-header fw-semibold">Meus casos</div>
                <ul class="list-group list-group-flush">
                    @forelse ($meus as $c)
                        <a class="list-group-item list-group-item-action" href="{{ route('juridico.casos.show', $c) }}">
                            <span class="badge text-bg-{{ $c->etapaCor() }} float-end">{{ $c->etapaDescricao() }}</span>
                            <div class="fw-semibold">{{ $c->numero }} · {{ $c->titulo }}</div>
                            <div class="small text-muted">{{ $c->associados->pluck('nome')->take(2)->join(', ') }}{{ $c->associados->count() > 2 ? ' e mais ' . ($c->associados->count() - 2) : '' }}</div>
                        </a>
                    @empty
                        <li class="list-group-item text-muted">Nenhum caso sob sua responsabilidade.</li>
                    @endforelse
                </ul>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card mb-3"><div class="card-header fw-semibold">Triagens respondidas pelos associados</div>
                <ul class="list-group list-group-flush">
                    @forelse ($triagensRespondidas as $t)
                        <a class="list-group-item list-group-item-action" href="{{ route('juridico.casos.show', $t->caso_id) }}">
                            <div class="fw-semibold">{{ $t->associado->nome }}</div>
                            <div class="small text-muted">{{ $t->caso->numero }} · respondida em {{ $t->respondida_em->format('d/m/Y H:i') }}</div>
                        </a>
                    @empty
                        <li class="list-group-item text-muted">Nada novo.</li>
                    @endforelse
                </ul>
            </div>
            <div class="card"><div class="card-header fw-semibold">Peças aguardando assinatura de advogado</div>
                <ul class="list-group list-group-flush">
                    @forelse ($pecasAguardando as $d)
                        <a class="list-group-item list-group-item-action" href="{{ route('juridico.casos.show', $d->caso_id) }}#documentos">
                            <div class="fw-semibold">{{ $d->titulo }}</div>
                            <div class="small text-muted">{{ $d->caso->numero }} · {{ $d->caso->titulo }}</div>
                        </a>
                    @empty
                        <li class="list-group-item text-muted">Nenhuma.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection
