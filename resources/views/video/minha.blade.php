@extends('layouts.main')

@section('title', 'ASPRA-RN - Atendimento por vídeo')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4" style="max-width: 900px">
        @include('minha-area._topo', ['titulo' => 'Atendimento por vídeo'])
        @if ($aberta)
            <div class="alert alert-primary d-flex justify-content-between align-items-center">
                <div><b>{{ $aberta->status === 'chamando' ? 'A ASPRA está chamando você para o vídeo!' : 'Você tem um atendimento por vídeo em aberto.' }}</b>
                    <div class="small">{{ \App\Models\Video\Sala::AREAS[$aberta->area] }}{{ $aberta->assunto ? ' – ' . $aberta->assunto : '' }}</div></div>
                <a href="{{ route('video.sala', $aberta) }}" class="btn btn-primary">Entrar</a>
            </div>
        @endif
        <p class="text-muted">Fale com a equipe da ASPRA por vídeo, de onde você estiver. Funciona no celular e no computador, e tem modo para <b>internet fraca</b> (só áudio). Você entra na sala de espera e vê quantas pessoas estão na sua frente.</p>
        <form method="POST" action="{{ route('minha-area.video.entrar') }}" class="card shadow-sm mb-4">@csrf
            <div class="card-body">
                <label class="form-label fw-semibold">Com qual setor você quer falar?</label>
                <div class="row g-2 mb-3">
                    @foreach ($areas as $k => $n)
                        <div class="col-md-4"><label class="card h-100 p-2" style="cursor:pointer"><span><input type="radio" name="area" value="{{ $k }}" required @checked($loop->first)> <b>{{ $n }}</b></span>
                            <span class="small text-muted">{{ $naFila[$k] ? $naFila[$k] . ' pessoa(s) aguardando agora' : 'Ninguém aguardando agora' }}</span>
                            @if ($k === 'plantao' && $semPlantonista)<span class="small text-danger"><i class="bi bi-exclamation-triangle"></i> {{ $semPlantonista }}</span>@endif</label></div>
                    @endforeach
                </div>
                <label class="form-label">Assunto (opcional)</label>
                <input name="assunto" class="form-control" maxlength="300" placeholder="Ex.: dúvida sobre a ação das promoções">
            </div>
            <div class="card-footer d-flex justify-content-between align-items-center">
                <span class="small text-muted">O navegador vai pedir permissão para usar a câmera e o microfone.</span>
                <button class="btn btn-primary"><i class="bi bi-camera-video"></i> Entrar na sala de espera</button>
            </div>
        </form>
        @if ($historico->isNotEmpty())
            <h5>Atendimentos anteriores</h5>
            <div class="list-group shadow-sm">
                @foreach ($historico as $h)
                    <div class="list-group-item d-flex justify-content-between align-items-center">
                        <div><b>{{ \App\Models\Video\Sala::AREAS[$h->area] }}</b> com {{ $h->atendente?->name ?? 'a equipe' }}
                            <div class="small text-muted">{{ $h->iniciada_em?->format('d/m/Y H:i') }} · {{ $h->duracao() }}{{ $h->assunto ? ' · ' . $h->assunto : '' }}</div></div>
                        <div class="d-flex flex-wrap gap-1 justify-content-end">@include('video._gravacoes', ['rota' => 'video.gravacao', 'de' => $h, 'texto' => 'Assistir gravação', 'classe' => 'btn btn-sm btn-outline-primary'])</div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endsection
