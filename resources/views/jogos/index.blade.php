@extends('layouts.main')

@section('title', 'ASPRA-RN - Espaço de lazer')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4" style="max-width: 1000px">
        @include('minha-area._topo', ['titulo' => 'Espaço de lazer'])
        <div class="row g-3">
            <div class="col-lg-8">
                <ul class="nav nav-pills mb-3" role="tablist">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#t-quiz" type="button"><i class="bi bi-patch-question"></i> Quiz da ASPRA</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#t-kids" type="button"><i class="bi bi-balloon"></i> Quiz das crianças</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#t-mem" type="button"><i class="bi bi-grid-3x3-gap"></i> Jogo da memória</button></li>
                </ul>
                <div class="tab-content">
                    @foreach (['t-quiz' => [$adulto, 'quiz', 'show active'], 't-kids' => [$infantil, 'quiz_infantil', '']] as $id => [$perguntas, $jogo, $cls])
                        <div class="tab-pane fade {{ $cls }}" id="{{ $id }}"><div class="card shadow-sm"><div class="card-body quiz" data-jogo="{{ $jogo }}" data-perguntas="{{ json_encode($perguntas, JSON_UNESCAPED_UNICODE) }}">
                            <div class="text-center py-4"><div class="fs-1">{{ $jogo === 'quiz' ? '🎖️' : '🎈' }}</div><p>{{ $jogo === 'quiz' ? 'Teste o que você sabe sobre a ASPRA, direitos e a vida militar.' : 'Perguntas fáceis e divertidas para os pequenos.' }}</p>
                                <button class="btn btn-primary btn-lg comecar" @disabled($perguntas->isEmpty())>Começar</button></div>
                        </div></div></div>
                    @endforeach
                    <div class="tab-pane fade" id="t-mem"><div class="card shadow-sm"><div class="card-body">
                        <div class="d-flex justify-content-between mb-2"><span>Encontre os pares! Jogadas: <strong id="mem-jog">0</strong></span><button class="btn btn-sm btn-outline-primary" id="mem-novo">Novo jogo</button></div>
                        <div id="mem" class="mem-grid"></div><div id="mem-fim" class="text-center mt-3"></div>
                    </div></div></div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card shadow-sm"><div class="card-header bg-primary text-white"><i class="bi bi-trophy"></i> <strong>Ranking de {{ now()->locale('pt_BR')->translatedFormat('F') }}</strong></div>
                    <ol class="list-group list-group-numbered list-group-flush">
                        @forelse ($ranking as $r)<li class="list-group-item d-flex justify-content-between"><span>{{ \Illuminate\Support\Str::of($r->user->name)->lower()->title()->explode(' ')->first() }}</span><span class="badge bg-warning text-dark">{{ $r->total }}</span></li>
                        @empty<li class="list-group-item text-muted small">Seja o primeiro do mês!</li>@endforelse
                    </ol>
                    <div class="card-footer small">Seus pontos no mês: <strong id="meus">{{ $meus }}</strong>
                        <form method="POST" action="{{ route('minha-area.jogos.ranking') }}" class="mt-1">@csrf<button class="btn btn-link btn-sm p-0">{{ auth()->user()->aparece_ranking ? 'Não mostrar meu nome no ranking' : 'Mostrar meu primeiro nome no ranking' }}</button></form></div>
                </div>
            </div>
        </div>
    </div>
    <style>
        .mem-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;max-width:440px;margin:auto}
        .mem-c{aspect-ratio:1;border-radius:12px;background:#0a499c;color:#fff;font-size:2.2rem;display:flex;align-items:center;justify-content:center;cursor:pointer;user-select:none;transition:transform .2s}
        .mem-c.v{background:#fff;color:#0a499c;border:2px solid #0a499c}.mem-c.ok{background:#d1e7dd;color:#0f5132;border-color:#0f5132}
        .quiz .op{display:block;width:100%;text-align:left;margin-bottom:8px}
    </style>
    <script>
        const csrf = @json(csrf_token()), urlPontos = @json(route('minha-area.jogos.pontuar'));
        async function pontuar(jogo, pontos) {
            try { const r = await fetch(urlPontos, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify({jogo, pontos})});
                const j = await r.json(); if (j.ok) document.getElementById('meus').textContent = j.total; return j; } catch (e) { return {}; }
        }
        document.querySelectorAll('.quiz').forEach(box => {
            const perguntas = JSON.parse(box.dataset.perguntas || '[]'); let i = 0, acertos = 0;
            const mostrar = () => {
                if (i >= perguntas.length) {
                    const pts = acertos * 10;
                    box.innerHTML = `<div class="text-center py-4"><div class="fs-1">${acertos === perguntas.length ? '🏆' : '👏'}</div><h4>Você acertou ${acertos} de ${perguntas.length}!</h4><p>+${pts} pontos</p><button class="btn btn-primary" onclick="location.reload()">Jogar de novo</button></div>`;
                    pontuar(box.dataset.jogo, pts).then(j => { if (j.mensagem) box.insertAdjacentHTML('beforeend', `<p class="small text-muted text-center">${j.mensagem}</p>`); });
                    return;
                }
                const q = perguntas[i];
                box.innerHTML = `<div class="small text-muted mb-1">Pergunta ${i + 1} de ${perguntas.length}</div><h5 class="mb-3"></h5><div class="ops"></div><div class="exp mt-2"></div>`;
                box.querySelector('h5').textContent = q.p;
                q.o.forEach((op, k) => { const b = document.createElement('button'); b.className = 'btn btn-outline-primary op'; b.textContent = op;
                    b.onclick = () => { box.querySelectorAll('.op').forEach(x => x.disabled = true); const certo = k === q.c; if (certo) acertos++;
                        b.className = 'btn op ' + (certo ? 'btn-success' : 'btn-danger'); box.querySelectorAll('.op')[q.c].className = 'btn btn-success op';
                        const e = box.querySelector('.exp'); e.innerHTML = `<div class="alert ${certo ? 'alert-success' : 'alert-warning'} py-2"></div><button class="btn btn-primary">Próxima</button>`;
                        e.querySelector('.alert').textContent = (certo ? 'Isso mesmo! ' : 'Quase! ') + (q.e || ''); e.querySelector('button').onclick = () => { i++; mostrar(); }; };
                    box.querySelector('.ops').appendChild(b); });
            };
            box.querySelector('.comecar')?.addEventListener('click', mostrar);
        });
        // Jogo da memória
        const icones = ['bi-star-fill', 'bi-shield-fill', 'bi-heart-fill', 'bi-sun-fill', 'bi-tree-fill', 'bi-bicycle', 'bi-balloon-fill', 'bi-music-note-beamed'];
        let abertas = [], jogadas = 0, pares = 0, trava = false;
        function novoJogo() {
            const g = document.getElementById('mem'); g.innerHTML = ''; document.getElementById('mem-fim').innerHTML = ''; abertas = []; jogadas = 0; pares = 0;
            document.getElementById('mem-jog').textContent = 0;
            [...icones, ...icones].sort(() => Math.random() - .5).forEach(ic => { const c = document.createElement('div'); c.className = 'mem-c'; c.dataset.ic = ic; c.innerHTML = '<i class="bi bi-question-lg"></i>';
                c.onclick = () => { if (trava || c.classList.contains('v')) return; c.classList.add('v'); c.innerHTML = `<i class="bi ${ic}"></i>`; abertas.push(c);
                    if (abertas.length === 2) { jogadas++; document.getElementById('mem-jog').textContent = jogadas; const [a, b] = abertas;
                        if (a.dataset.ic === b.dataset.ic) { a.classList.add('ok'); b.classList.add('ok'); abertas = []; pares++;
                            if (pares === icones.length) { const pts = Math.max(10, 100 - (jogadas - icones.length) * 4); document.getElementById('mem-fim').innerHTML = `<h4>🎉 Parabéns! ${jogadas} jogadas.</h4><p>+${pts} pontos</p>`; pontuar('memoria', pts); }
                        } else { trava = true; setTimeout(() => { [a, b].forEach(x => { x.classList.remove('v'); x.innerHTML = '<i class="bi bi-question-lg"></i>'; }); abertas = []; trava = false; }, 800); } } };
                g.appendChild(c); });
        }
        document.getElementById('mem-novo').onclick = novoJogo; novoJogo();
    </script>
@endsection
