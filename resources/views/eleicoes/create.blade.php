@extends('layouts.main')

@section('title', 'ASPRA-RN - Nova eleição')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 800px">
        <h3 class="mb-3">Nova eleição</h3>

        <div class="card shadow-sm">
            <div class="card-body">
                <form method="POST" action="{{ route('eleicoes.store') }}">
                    @csrf
                    @include('eleicoes._form')

                    <div class="d-flex justify-content-between">
                        <a href="{{ route('eleicoes.index') }}" class="btn btn-outline-secondary">Voltar</a>
                        <button type="submit" class="btn btn-primary">Salvar rascunho</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
