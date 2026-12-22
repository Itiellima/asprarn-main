@extends('layouts.main')

@section('title', 'ASPRA-RN - Protocolo ' . $p->numero)

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <a href="{{ route('meus-protocolos.index') }}" class="small"><i class="bi bi-arrow-left"></i> Meus protocolos</a>

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mt-2 mb-3">
            <div>
                <h3 class="mb-1">Protocolo {{ $p->numero }}</h3>
                <div class="text-muted">{{ $p->tipo->nome }} · {{ $p->assunto }}</div>
                <div class="small text-muted">Aberto em {{ $p->created_at->format('d/m/Y H:i') }}
                    @if ($p->emTramitacao() && $p->abertoEm->isNotEmpty()) · está com: {{ $p->abertoEm->pluck('nome')->join(', ') }} @endif</div>
            </div>
            <span class="badge fs-6 bg-{{ $p->statusCor() }}">{{ $p->statusDescricao() }}</span>
        </div>

        @if ($p->aguardando_interessado)
            @php $pedido = $andamentos->firstWhere('tipo', 'diligencia'); @endphp
            <div class="card border-warning shadow-sm mb-4">
                <div class="card-header bg-warning"><strong>A ASPRA pediu algo a você</strong> (até {{ $p->prazo_interessado?->format('d/m/Y') }})</div>
                <div class="card-body">
                    <p>{{ $pedido?->descricao }}</p>
                    <form action="{{ route('meus-protocolos.responder', $p) }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <textarea name="texto" rows="3" class="form-control mb-2" required placeholder="Sua resposta"></textarea>
                        <input type="file" name="anexos[]" multiple accept="application/pdf,image/jpeg,image/png" class="form-control mb-1">
                        <div class="form-text mb-2">PDF, JPG ou PNG; até 10 MB cada e 20 MB no total.</div>
                        <div class="d-flex gap-2">
                            <input type="password" name="senha" class="form-control" style="max-width: 240px" required placeholder="Sua senha" autocomplete="current-password">
                            <button class="btn btn-warning">Enviar resposta</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        <div class="row g-4">
            <div class="col-lg-5">
                <div class="card shadow-sm">
                    <div class="card-header"><strong>Documentos</strong></div>
                    <ul class="list-group list-group-flush small">
                        @forelse ($documentos as $d)
                            <li class="list-group-item {{ $d->cancelado() ? 'text-muted text-decoration-line-through' : '' }}">
                                @if ($d->cancelado())
                                    {{ $d->especieDescricao() }} – {{ $d->titulo }} (cancelado)
                                @else
                                    <a href="{{ route('meus-protocolos.documento', $d) }}" target="_blank">{{ $d->especieDescricao() }} – {{ $d->titulo }}</a>
                                @endif
                                <div class="text-muted">{{ $d->created_at->format('d/m/Y') }} · {{ $d->enviado_pelo_interessado ? 'enviado por você' : 'ASPRA' }}</div>
                            </li>
                        @empty
                            <li class="list-group-item text-muted">Nenhum documento disponível.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="card shadow-sm">
                    <div class="card-header"><strong>Andamento</strong></div>
                    <ul class="list-group list-group-flush small">
                        @foreach ($andamentos as $a)
                            <li class="list-group-item"><span class="text-muted">{{ $a->created_at->format('d/m/Y H:i') }}</span> – {{ $a->descricao }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection
