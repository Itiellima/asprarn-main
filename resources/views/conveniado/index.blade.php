@extends('layouts.main')

@section('title', 'ASPRA-RN - Empresa conveniada')

@section('content')
    <div class="container py-4" style="max-width: 900px">
        <h3 class="mb-0">{{ $empresa->nome }}</h3>
        <p class="text-muted small">Área da empresa conveniada da ASPRA PM/RN. Confira a guia do associado e confirme o atendimento.</p>
        @if (\Illuminate\Support\Facades\Route::has('reunioes.index'))
            <a href="{{ route('reunioes.index') }}" class="btn btn-primary mb-3"><i class="bi bi-camera-video"></i> Atendimentos por vídeo (psicologia e outros)</a>
        @endif
        <form method="GET" class="card card-body shadow-sm mb-3 d-flex flex-row gap-2">
            <input name="busca" value="{{ $termo }}" class="form-control form-control-lg" placeholder="Código da guia (ex.: AB12-3456) ou CPF do associado" required autofocus>
            <button class="btn btn-primary btn-lg">Conferir</button>
        </form>
        @if ($resultado !== null)
            @forelse ($resultado as $g)
                <div class="card shadow-sm mb-2 border-{{ $g->valida() ? 'success' : 'secondary' }}">
                    <div class="card-body d-flex flex-wrap justify-content-between gap-2 align-items-center">
                        <div><div class="fs-5"><strong>{{ $g->codigo }}</strong> <span class="badge bg-{{ $g->valida() ? 'success' : 'secondary' }}">{{ $g->situacao() }}</span></div>
                            <div>{{ $g->servico?->nome }}</div><div>Paciente/aluno: <strong>{{ $g->beneficiario }}</strong>{{ $g->parentesco ? ' (dependente – ' . $g->parentesco . ')' : ' (titular)' }}</div>
                            <div class="small text-muted">@if ($g->validade)Válida até {{ $g->validade->format('d/m/Y') }}@endif @if ($g->valor !== null) · associado paga R$ {{ number_format($g->valor, 2, ',', '.') }}@endif
                                @if ($g->status === 'realizada') · atendido em {{ $g->realizada_em?->format('d/m/Y') }}@endif</div></div>
                        @if ($g->valida())
                            <form method="POST" action="{{ route('conveniado.confirmar', $g) }}" class="d-flex flex-column gap-1">@csrf
                                <input name="profissional" class="form-control form-control-sm" placeholder="Profissional que atendeu" maxlength="150">
                                <button class="btn btn-success">Confirmar atendimento</button></form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="alert alert-warning">Nenhuma guia autorizada encontrada para esta empresa. Peça ao associado para gerar a guia em "Convênios" na Minha Página.</div>
            @endforelse
        @endif
        <div class="card shadow-sm mt-4">
            <div class="card-header d-flex justify-content-between"><strong>Atendimentos confirmados neste mês ({{ $realizadas->count() }})</strong><a href="{{ route('conveniado.relatorio') }}" class="btn btn-sm btn-outline-dark">Baixar planilha</a></div>
            <ul class="list-group list-group-flush small">
                @forelse ($realizadas as $g)<li class="list-group-item d-flex justify-content-between"><span>{{ $g->realizada_em->format('d/m/Y') }} · {{ $g->codigo }} · {{ $g->beneficiario }} – {{ $g->servico?->nome }}</span><span>{{ $g->profissional }}</span></li>
                @empty<li class="list-group-item text-muted">Nenhum ainda.</li>@endforelse
            </ul>
        </div>
    </div>
@endsection
