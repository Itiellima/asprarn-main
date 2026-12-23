@extends('layouts.main')
@section('title', 'Casos – Jurídico ASPRA-RN')
@section('content')
@include('juridico._nav')
<div class="container-fluid px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h4 class="mb-0">Casos</h4>
        <div class="d-flex gap-2">
            <div class="btn-group">
                <a href="{{ request()->fullUrlWithQuery(['ver' => null]) }}" class="btn btn-outline-secondary {{ $kanban ? '' : 'active' }}"><i class="bi bi-list-ul"></i> Lista</a>
                <a href="{{ request()->fullUrlWithQuery(['ver' => 'quadro', 'page' => null]) }}" class="btn btn-outline-secondary {{ $kanban ? 'active' : '' }}"><i class="bi bi-kanban"></i> Quadro</a>
            </div>
            <a href="{{ route('juridico.casos.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Abrir caso</a>
        </div>
    </div>

    <form class="row g-2 mb-3">
        <input type="hidden" name="ver" value="{{ request('ver') }}">
        <div class="col-md-4"><input name="q" value="{{ request('q') }}" class="form-control" placeholder="Nº do caso, título, nº do processo, nome ou CPF"></div>
        <div class="col-md-3"><select name="categoria" class="form-select"><option value="">Todos os tipos</option>
            @foreach (\App\Models\Juridico\TipoCaso::CATEGORIAS as $k => $v)<option value="{{ $k }}" @selected(request('categoria') === $k)>{{ $v }}</option>@endforeach</select></div>
        @unless ($kanban)
            <div class="col-md-2"><select name="etapa" class="form-select"><option value="">Todas as etapas</option>
                @foreach (\App\Models\Juridico\Caso::ETAPAS as $k => [$v])<option value="{{ $k }}" @selected(request('etapa') === $k)>{{ $v }}</option>@endforeach</select></div>
        @endunless
        <div class="col-md-2 d-flex align-items-center"><div class="form-check"><input class="form-check-input" type="checkbox" name="meus" value="1" id="meus" @checked(request('meus'))><label class="form-check-label" for="meus">Só os meus</label></div></div>
        <div class="col-md-1"><button class="btn btn-primary w-100">Filtrar</button></div>
    </form>

    @if ($kanban)
        <div class="d-flex gap-2 overflow-auto pb-2">
            @foreach (\App\Models\Juridico\Caso::ETAPAS as $etapa => [$nome, $cor, $icone])
                @continue($etapa === 'encerrado')
                <div class="etapa-col flex-fill">
                    <div class="fw-semibold mb-2 text-{{ $cor }}"><i class="bi {{ $icone }}"></i> {{ $nome }} <span class="badge text-bg-light">{{ ($casos[$etapa] ?? collect())->count() }}</span></div>
                    @foreach ($casos[$etapa] ?? [] as $c)
                        <a href="{{ route('juridico.casos.show', $c) }}" class="card mb-2 text-decoration-none text-dark border-{{ $cor }}"><div class="card-body p-2">
                            <div class="small text-muted">{{ $c->numero }} @if ($c->sigiloso)<i class="bi bi-lock-fill text-danger" title="Sigiloso"></i>@endif</div>
                            <div class="fw-semibold small">{{ $c->titulo }}</div>
                            <div class="small text-muted">{{ $c->associados->first()?->nome }}{{ $c->associados->count() > 1 ? ' +' . ($c->associados->count() - 1) : '' }}</div>
                            <div class="small">{{ $c->responsaveis->pluck('name')->map(fn ($n) => preg_replace('/^(Dra?\.?|Sr\.?|Sra\.?)\s+/u', '', $n))->map(fn ($n) => explode(' ', $n)[0])->join(', ') }}</div>
                        </div></a>
                    @endforeach
                </div>
            @endforeach
        </div>
    @else
        <div class="card"><div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Caso</th><th>Associado(s)</th><th>Tipo</th><th>Processo</th><th>Responsáveis</th><th>Etapa</th></tr></thead>
                <tbody>
                    @forelse ($casos as $c)
                        <tr onclick="location='{{ route('juridico.casos.show', $c) }}'" style="cursor:pointer">
                            <td><div class="fw-semibold">{{ $c->numero }} @if ($c->sigiloso)<i class="bi bi-lock-fill text-danger" title="Sigiloso"></i>@endif</div><div class="small">{{ $c->titulo }}</div></td>
                            <td class="small">{{ $c->associados->pluck('nome')->take(2)->join(', ') }}{{ $c->associados->count() > 2 ? ' e mais ' . ($c->associados->count() - 2) : '' }}</td>
                            <td class="small">{{ $c->tipo->nome }}</td>
                            <td class="small text-nowrap">{{ $c->numero_processo }}</td>
                            <td class="small">{{ $c->responsaveis->pluck('name')->join(', ') }}</td>
                            <td><span class="badge text-bg-{{ $c->etapaCor() }}">{{ $c->etapaDescricao() }}</span>@if ($c->resultado)<div class="small text-muted">{{ $c->resultadoDescricao() }}</div>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Nenhum caso encontrado.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div></div>
        <div class="mt-3">{{ $casos->links() }}</div>
    @endif
</div>
@endsection
