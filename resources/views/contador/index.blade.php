@extends('contador._layout')
@section('contador')
    @if ($resumo)@include('contador._resumo')@endif
    <p class="small text-muted">Período {{ $de->format('d/m/Y') }} a {{ $ate->format('d/m/Y') }}. Use os menus acima. As áreas que aparecem são as que a ASPRA liberou para você.</p>
@endsection
