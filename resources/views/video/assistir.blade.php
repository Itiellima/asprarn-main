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
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        @if (!$publica && ($precisaAceitar ?? false))
            {{-- Aviso antes de entrar: a presença passa a ser registrada pelo sistema --}}
            <div class="card shadow-sm border-primary" id="aviso-presenca">
                <div class="card-header text-white fw-semibold" style="background:#0a499c"><i class="bi bi-person-check"></i> Antes de entrar</div>
                <div class="card-body">
                    <p class="mb-2">Esta {{ mb_strtolower(\App\Models\Video\Transmissao::TIPOS[$t->tipo]) }} tem <b>lista de presença</b>.
                        Ao pedir para entrar, <b>a sua presença será registrada pelo sistema</b>:</p>
                    <ul class="small mb-3">
                        <li>seu nome e matrícula, a hora em que entrou e o tempo que ficou assistindo;</li>
                        <li>você recebe um <b>código</b> para conferir a sua presença depois;</li>
                        <li>se houver votação, você vota por aqui e o seu voto também é registrado, com código.</li>
                    </ul>
                    <form method="POST" action="{{ route('minha-area.transmissao.entrar', $t) }}">@csrf
                        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="ciente" value="1" id="ciente" required>
                            <label class="form-check-label" for="ciente">Estou ciente de que a minha presença será registrada.</label></div>
                        <button class="btn btn-primary"><i class="bi bi-box-arrow-in-right"></i> Entendi e quero entrar</button>
                    </form>
                </div>
            </div>
        @else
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
        @if (!$publica && ($presenca ?? null))
            <div class="alert alert-light border small mt-2 mb-2 d-flex flex-wrap justify-content-between gap-2">
                <span><i class="bi bi-check-circle text-success"></i> Sua presença foi registrada às <b>{{ $presenca->entrou_em->format('H:i') }}</b>{{ $t->status === 'ao_vivo' ? ' e continua sendo contada enquanto você assiste' : '' }}.</span>
                <span>Código: <b class="font-monospace">{{ $presenca->codigo }}</b> · <a href="{{ route('transmissao.conferir', ['codigo' => $presenca->codigo]) }}" target="_blank">conferir</a></span>
            </div>
            <div id="votacoes"></div>
            @if (($meusVotos ?? collect())->isNotEmpty())
                <div class="card mt-2"><div class="card-body small"><b>Seus votos registrados</b>
                    @foreach ($meusVotos as $mv)<div>{{ $mv->votacao->pergunta }} — {{ $mv->opcao ?? 'voto secreto' }} · {{ $mv->votado_em->format('H:i') }} · código <span class="font-monospace">{{ $mv->codigo }}</span></div>@endforeach
                </div></div>
            @endif
            @if ($t->status === 'ao_vivo')
            <script>
                (function () {
                    const caixa = document.getElementById('votacoes');
                    const token = '{{ csrf_token() }}';
                    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
                    function desenhar(lista) {
                        caixa.innerHTML = lista.map((v) => v.votou
                            ? `<div class="alert alert-success small"><b>${esc(v.pergunta)}</b><br>Seu voto já foi registrado.</div>`
                            : `<div class="card border-warning shadow-sm mb-2"><div class="card-header fw-semibold" style="background:#fff3cd"><i class="bi bi-check2-square"></i> Votação aberta</div><div class="card-body">
                                <p class="mb-2"><b>${esc(v.pergunta)}</b></p>
                                <div class="small text-muted mb-2">${v.modo === 'secreto' ? 'Votação secreta: o sistema registra que você votou, mas não em quê.' : 'Votação nominal: o seu voto fica registrado com o seu nome.'}</div>
                                <div class="d-flex flex-wrap gap-2">${v.opcoes.map((o) => `<button class="btn btn-outline-primary" data-url="${esc(v.url)}" data-opcao="${esc(o)}">${esc(o)}</button>`).join('')}</div>
                                <div class="small mt-2 text-danger" data-erro></div></div></div>`).join('');
                        caixa.querySelectorAll('button[data-opcao]').forEach((b) => b.onclick = () => {
                            if (!confirm('Confirmar o voto: ' + b.dataset.opcao + '? Depois de registrado, não pode ser mudado.')) return;
                            fetch(b.dataset.url, {method: 'POST', headers: {'X-CSRF-TOKEN': token, Accept: 'application/json', 'Content-Type': 'application/json'}, credentials: 'same-origin', body: JSON.stringify({opcao: b.dataset.opcao})})
                                .then((r) => r.json()).then((d) => { if (d.ok) { alert(d.mensagem); location.reload(); } else { b.closest('.card-body').querySelector('[data-erro]').textContent = d.erro || 'Não foi possível votar.'; } });
                        });
                    }
                    function atualizar() {
                        fetch('{{ route('minha-area.transmissao.presenca', $t) }}', {method: 'POST', headers: {'X-CSRF-TOKEN': token, Accept: 'application/json'}, credentials: 'same-origin'})
                            .then((r) => r.json()).then((d) => { if (d.status !== 'ao_vivo') { location.reload(); return; } desenhar(d.votacoes || []); }).catch(() => {});
                    }
                    atualizar();
                    setInterval(atualizar, 30000);
                })();
            </script>
            @endif
        @endif
        @endif
    </div>
@endsection
