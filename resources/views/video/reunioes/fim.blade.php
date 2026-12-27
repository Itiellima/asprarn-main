@extends('layouts.main')

@section('title', 'ASPRA-RN - Reunião encerrada')

@section('content')
    @auth @include('dashboard.layouts.nav-dashboard') @endauth
    <div class="container py-5 text-center" style="max-width: 560px">
        <div style="font-size:3rem;color:#0a499c"><i class="bi bi-check-circle"></i></div>
        <h4>Esta reunião foi encerrada</h4>
        @if ($p && $p->codigo_presenca)
            <p>Sua presença foi registrada{{ $p->segundos ? ' (' . $p->minutos() . ' min de participação)' : '' }}.<br>
                Código de conferência da presença: <b class="font-monospace fs-5">{{ $p->codigo_presenca }}</b></p>
            <p class="small text-muted">Qualquer pessoa pode conferir este código em <a href="{{ route('transmissao.conferir') }}">{{ route('transmissao.conferir') }}</a>.</p>
        @endif
        @if ($gestor)<a href="{{ route('reunioes.show', $reuniao) }}" class="btn btn-primary">Ver a reunião, a ata e o relatório</a>@endif
    </div>
@endsection
