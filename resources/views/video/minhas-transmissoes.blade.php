@extends('layouts.main')

@section('title', 'ASPRA-RN - Transmissões')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4" style="max-width: 900px">
        @include('minha-area._topo', ['titulo' => 'Transmissões ao vivo'])
        <p class="text-muted">Assembleias, reuniões e movimentos da ASPRA, ao vivo e gravados. Se a internet estiver lenta, no player escolha a qualidade 144p ou 240p (engrenagem).</p>
        <div class="list-group shadow-sm">
            @forelse ($lista as $t)
                <a href="{{ route('minha-area.transmissao', $t) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    <div><b>{{ $t->titulo }}</b><div class="small text-muted">{{ \App\Models\Video\Transmissao::TIPOS[$t->tipo] }} · {{ $t->inicio_previsto->format('d/m/Y H:i') }}</div></div>
                    <span class="badge text-bg-{{ \App\Models\Video\Transmissao::STATUS[$t->status][1] }}">{{ $t->status === 'encerrada' ? 'Gravação' : \App\Models\Video\Transmissao::STATUS[$t->status][0] }}</span>
                </a>
            @empty
                <div class="list-group-item text-muted">Nenhuma transmissão por enquanto.</div>
            @endforelse
        </div>
    </div>
@endsection
