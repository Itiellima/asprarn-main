@extends('layouts.main')

@section('title', 'ASPRA-RN - Eleições')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h3 class="mb-0">Eleições</h3>
                <p class="text-muted mb-0">Eleições oficiais com voto secreto</p>
            </div>
            <a href="{{ route('eleicoes.create') }}" class="btn btn-primary">
                <i class="fa-solid fa-plus me-1"></i> Nova eleição
            </a>
        </div>

        <div class="row g-3">
            @forelse ($eleicoes as $eleicao)
                <div class="col-md-6 col-lg-4">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <h5 class="card-title">{{ $eleicao->titulo }}</h5>
                            <p class="mb-1 text-muted">Cargo: {{ $eleicao->cargo }}</p>
                            <p class="mb-1 small">
                                {{ $eleicao->inicio->format('d/m/Y H:i') }} até {{ $eleicao->fim->format('d/m/Y H:i') }}
                            </p>
                            <p class="mb-2 small">{{ $eleicao->candidatos_count }} candidato(s)</p>
                            <span @class([
                                'badge',
                                'bg-secondary' => $eleicao->emRascunho(),
                                'bg-success' => $eleicao->recebendoVotos(),
                                'bg-warning text-dark' => $eleicao->status === \App\Models\Eleicao::ABERTA && !$eleicao->recebendoVotos(),
                                'bg-primary' => $eleicao->apurada(),
                                'bg-danger' => $eleicao->cancelada(),
                            ])>{{ $eleicao->situacaoDescricao() }}</span>
                        </div>
                        <div class="card-footer bg-white text-end">
                            <a href="{{ route('eleicoes.show', $eleicao) }}" class="btn btn-sm btn-outline-primary">Abrir</a>
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-12">
                    <div class="alert alert-info mb-0">Nenhuma eleição cadastrada.</div>
                </div>
            @endforelse
        </div>
    </div>
@endsection
