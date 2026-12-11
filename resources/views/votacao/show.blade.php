@extends('layouts.main')

@section('title', 'ASPRA-RN - ' . $eleicao->titulo)

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 900px">
        <h3 class="mb-1">{{ $eleicao->titulo }}</h3>
        <p class="text-muted">
            Cargo: {{ $eleicao->cargo }} · votação de {{ $eleicao->inicio->format('d/m/Y H:i') }}
            até {{ $eleicao->fim->format('d/m/Y H:i') }}
        </p>

        @if ($eleicao->descricao)
            <div class="alert alert-light border" style="white-space: pre-line">{{ $eleicao->descricao }}</div>
        @endif

        @if ($eleicao->cancelada())
            <div class="alert alert-danger">
                <h5 class="alert-heading">
                    <i class="fa-solid fa-ban me-1"></i>
                    Eleição {{ $eleicao->anulada() ? 'anulada' : 'cancelada' }} em {{ $eleicao->cancelada_em->format('d/m/Y \à\s H:i') }}
                </h5>
                <p class="mb-1" style="white-space: pre-line"><strong>Motivo:</strong> {{ $eleicao->motivo_cancelamento }}</p>
                <p class="mb-0">
                    @if ($eleicao->anulada())
                        O resultado abaixo não tem validade.
                    @else
                        Os votos não foram contados.
                    @endif
                    Se houver nova eleição, ela aparecerá no seu painel.
                </p>
            </div>
            @if ($eleicao->anulada())
                @include('eleicoes._resultado', ['eleicao' => $eleicao])
            @endif

        @elseif ($eleicao->apurada())
            {{-- Resultado --}}
            <p class="{{ $eleitor->votou_em ? 'text-success' : 'text-muted' }}">
                {{ $eleitor->votou_em ? 'Você votou em ' . $eleitor->votou_em->format('d/m/Y \à\s H:i') . '.' : 'Você não votou nesta eleição.' }}
            </p>
            @include('eleicoes._resultado', ['eleicao' => $eleicao])

        @elseif ($eleitor->votou_em)
            {{-- Comprovante: não diz em quem votou, porque o sistema não guarda essa ligação --}}
            <div class="card shadow-sm border-success text-center">
                <div class="card-body py-5">
                    <i class="fa-solid fa-circle-check text-success" style="font-size: 3rem"></i>
                    <h4 class="mt-3">Voto registrado</h4>
                    <p class="mb-1">Você votou em {{ $eleitor->votou_em->format('d/m/Y \à\s H:i') }}.</p>
                    <p class="text-muted mb-0">
                        Seu voto é secreto: nem a diretoria nem o sistema sabem em quem você votou.<br>
                        O resultado sai depois de {{ $eleicao->fim->format('d/m/Y \à\s H:i') }}.
                    </p>
                </div>
            </div>

        @elseif ($eleicao->recebendoVotos())
            {{-- Cédula --}}
            <form method="GET" action="{{ route('votacao.confirmar', $eleicao) }}">
                <p class="fw-bold mb-2">Escolha um candidato para {{ $eleicao->cargo }}:</p>

                <div class="row g-3 mb-4">
                    @foreach ($candidatos as $candidato)
                        <div class="col-6 col-md-4">
                            <input type="radio" class="btn-check" name="candidato" value="{{ $candidato->id }}"
                                id="candidato-{{ $candidato->id }}" required>
                            <label class="btn btn-outline-primary w-100 h-100 py-3 d-flex flex-column align-items-center gap-2"
                                for="candidato-{{ $candidato->id }}">
                                @include('eleicoes._foto', ['candidato' => $candidato, 'tamanho' => 96])
                                <span class="fw-bold">{{ $candidato->nome }}</span>
                            </label>
                        </div>
                    @endforeach
                </div>

                <div class="d-flex justify-content-between align-items-center">
                    <small class="text-muted">Os candidatos aparecem em ordem sorteada.</small>
                    <button type="submit" class="btn btn-primary btn-lg">Continuar</button>
                </div>
            </form>

        @else
            <div class="alert alert-info">{{ $eleicao->situacaoDescricao() }}.</div>
        @endif

        <div class="mt-4">
            <a href="{{ route('dashboard') }}" class="btn btn-outline-secondary">Voltar ao painel</a>
        </div>
    </div>
@endsection
