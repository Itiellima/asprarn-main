@extends('layouts.main')

@section('title', 'ASPRA-RN - Confirmar voto')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 560px">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white">Confirme seu voto</div>
            <div class="card-body text-center">
                <p class="mb-3">{{ $eleicao->titulo }}</p>

                <div class="d-flex flex-column align-items-center gap-2 mb-3">
                    @include('eleicoes._foto', ['candidato' => $candidato, 'tamanho' => 120])
                    <span class="fs-4">
                        Você está votando em <strong>{{ $candidato->nome }}</strong> para {{ $eleicao->cargo }}.
                    </span>
                </div>

                <div class="alert alert-warning text-start">
                    <i class="fa-solid fa-triangle-exclamation me-1"></i>
                    O voto é secreto e <strong>não pode ser alterado</strong> depois de confirmado.
                </div>

                <form method="POST" action="{{ route('votacao.votar', $eleicao) }}" class="text-start">
                    @csrf
                    <input type="hidden" name="candidato_id" value="{{ $candidato->id }}">

                    <label for="password" class="form-label">Digite sua senha para confirmar</label>
                    <input type="password" id="password" name="password" required autocomplete="current-password"
                        class="form-control mb-3 @error('password') is-invalid @enderror">
                    @error('password') <div class="invalid-feedback d-block mb-3">{{ $message }}</div> @enderror

                    <div class="d-flex justify-content-between">
                        <a href="{{ route('votacao.show', $eleicao) }}" class="btn btn-outline-secondary">Voltar</a>
                        <button type="submit" class="btn btn-success">
                            <i class="fa-solid fa-check me-1"></i> Confirmar voto
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
