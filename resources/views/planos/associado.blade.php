@extends('layouts.main')

@section('title', 'Plano do associado')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-3">
        <a href="{{ route('planos.associados.index') }}" class="small">&larr; Planos dos associados</a>
        <h3 class="mt-1">{{ $associado->nome }}</h3>
        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif
        @include('associado._plano')
    </div>
@endsection
