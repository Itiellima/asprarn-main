@extends('layouts.main')

@section('title', 'ASPRA-RN - ' . $t->titulo)

@section('content')
    @unless ($publica) @include('dashboard.layouts.nav-dashboard') @endunless
    <div class="container py-4" style="max-width: 1000px">
        @unless ($publica) @include('minha-area._topo', ['titulo' => 'Transmissão']) @endunless
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h4 class="mb-0">{{ $t->titulo }}</h4>
            <span class="badge text-bg-{{ \App\Models\Video\Transmissao::STATUS[$t->status][1] }}" id="t-status">{{ \App\Models\Video\Transmissao::STATUS[$t->status][0] }}</span>
        </div>
        <div class="small text-muted mb-2">{{ \App\Models\Video\Transmissao::TIPOS[$t->tipo] }} · {{ $t->inicio_previsto->format('d/m/Y \à\s H:i') }}</div>
        @php $link = $t->linkAtual(); $embed = \App\Models\Video\Transmissao::embed($link); @endphp
        @if ($t->status === 'agendada' && !$link)
            <div class="card text-center p-5 shadow-sm"><div style="font-size:3rem;color:#0a499c"><i class="bi bi-broadcast"></i></div><h5>A transmissão começa em {{ $t->inicio_previsto->format('d/m/Y \à\s H:i') }}</h5><p class="text-muted">Volte nesta página na hora marcada.</p></div>
        @elseif ($embed)
            <div class="ratio ratio-16x9 rounded overflow-hidden shadow-sm"><iframe src="{{ $embed }}" title="{{ $t->titulo }}" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen loading="lazy"></iframe></div>
            <div class="small text-muted mt-1">Internet lenta? Toque na engrenagem do player e escolha 144p ou 240p.</div>
        @elseif ($link)
            <div class="card p-4 text-center shadow-sm"><p>Esta transmissão é feita em outra plataforma.</p><a href="{{ $link }}" target="_blank" rel="noopener" class="btn btn-primary">Assistir</a></div>
        @else
            <div class="alert alert-secondary">A gravação ainda não está disponível.</div>
        @endif
        @if ($t->descricao)<div class="card mt-3"><div class="card-body small"><b>Pauta:</b> {{ $t->descricao }}</div></div>@endif
        @if (!$publica && $t->lista_presenca && $t->status === 'ao_vivo')
            <div class="small text-success mt-2"><i class="bi bi-check-circle"></i> Sua presença está sendo registrada enquanto você assiste.</div>
            <script>setInterval(() => fetch('{{ route('minha-area.transmissao.presenca', $t) }}', {method: 'POST', headers: {'X-CSRF-TOKEN': '{{ csrf_token() }}', Accept: 'application/json'}, credentials: 'same-origin'}).then((r) => r.json()).then((d) => { if (d.status !== 'ao_vivo') location.reload(); }).catch(() => {}), 60000);</script>
        @endif
    </div>
@endsection
