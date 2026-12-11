@extends('layouts.main')

@section('title', 'ASPRA-RN - Editar advogado')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 720px">
        <h3 class="mb-3">Editar advogado</h3>

        <div class="card shadow-sm">
            <div class="card-body">
                <form method="POST" action="{{ route('advogados.update', $advogado) }}">
                    @csrf
                    @method('PUT')
                    @include('atendimentos.advogados._form')

                    <div class="d-flex justify-content-between mt-3">
                        <a href="{{ route('advogados.index') }}" class="btn btn-outline-secondary">Voltar</a>
                        <button class="btn btn-primary">Salvar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
