@extends('layouts.main')

@section('title', 'ASPRA-RN - Meus processos')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 1000px">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h3 class="mb-1">Meus processos</h3>
                <p class="text-muted small mb-0">Processos que os advogados da ASPRA acompanham para você, com as informações públicas do tribunal. Dúvidas: fale com o Jurídico da ASPRA.</p>
            </div>
            <form method="POST" action="{{ route('meus-processos.arquivados') }}">@csrf
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="ocultar" onchange="this.form.submit()" @checked($ocultar)>
                    <label class="form-check-label small" for="ocultar">Esconder os processos arquivados{{ $arquivados ? " ({$arquivados})" : '' }}</label></div>
            </form>
        </div>

        @forelse ($casos as $caso)
            <div class="card shadow-sm mb-3 {{ $caso->encerrado() ? 'border-secondary' : 'border-primary' }}">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 {{ $caso->encerrado() ? '' : 'bg-primary text-white' }}">
                    <div><strong>{{ $caso->titulo }}</strong><div class="small {{ $caso->encerrado() ? 'text-muted' : '' }}">{{ $caso->tipo?->nome }} · caso {{ $caso->numero }}</div></div>
                    <span class="badge bg-{{ $caso->encerrado() ? 'secondary' : 'light text-dark' }}">{{ $caso->encerrado() ? 'Arquivado' : 'Ativo' }} · {{ $caso->etapaDescricao() }}@if ($caso->encerrado() && $caso->resultadoDescricao()) – {{ $caso->resultadoDescricao() }}@endif</span>
                </div>
                <div class="card-body small">
                    @include('juridico.casos._dados_publicos', ['caso' => $caso, 'limite' => 10])
                    @if ($caso->documentos->isNotEmpty())
                        <div class="fw-semibold mt-2 mb-1"><i class="bi bi-file-earmark-text"></i> Decisões para ler</div>
                        @foreach ($caso->documentos as $d)<a class="d-block" target="_blank" href="{{ route('meus-processos.documento', $d) }}">{{ $d->titulo }}</a>@endforeach
                    @endif
                    @if ($caso->andamentos->isNotEmpty())
                        <details class="mt-2"><summary>Recados da equipe da ASPRA ({{ $caso->andamentos->count() }})</summary>
                            <ul class="list-unstyled mt-1 mb-0">@foreach ($caso->andamentos as $a)<li class="mb-1"><span class="text-muted">{{ $a->created_at?->format('d/m/Y') }}</span> – {{ $a->descricao }}</li>@endforeach</ul>
                        </details>
                    @endif
                </div>
            </div>
        @empty
            <div class="alert alert-light border">{{ $ocultar && $arquivados ? 'Nenhum processo ativo. Desligue "Esconder os processos arquivados" para ver os antigos.' : 'Você não tem processos acompanhados pela ASPRA no momento.' }}</div>
        @endforelse
    </div>
@endsection
