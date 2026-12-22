@extends('layouts.main')

@section('title', 'ASPRA-RN - Editar regional')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 560px">
        <a href="{{ route('regionais.index') }}" class="btn btn-link px-0 mb-2"><i class="bi bi-arrow-left"></i> Regionais</a>

        <div class="card shadow-sm">
            <div class="card-header"><strong>Editar {{ $regional->nome }}</strong></div>
            <div class="card-body">
                <form action="{{ route('regionais.update', $regional) }}" method="POST">
                    @csrf @method('PUT')
                    @include('controle.regionais._form')
                    <button class="btn btn-primary w-100">Salvar</button>
                </form>
            </div>
        </div>
    </div>
@endsection
