@extends('layouts.main')

@section('title', 'ASPRA-RN - ' . $pub->titulo)

@section('content')
    <div class="container py-5" style="max-width: 900px">
        <a href="{{ route('comunicados.site') }}" class="small"><i class="bi bi-arrow-left"></i> Editais e comunicados</a>
        <h2 class="mt-2 mb-1">{{ $pub->titulo }}</h2>
        <div class="small text-muted mb-3">Publicado em {{ $pub->publicado_em->format('d/m/Y') }}</div>
        @include('comunicados._documento', ['doc' => $pub->documento])
    </div>
@endsection
