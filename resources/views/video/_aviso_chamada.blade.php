{{-- Aviso de chamada por vídeo: aparece em qualquer tela para quem atende o setor (ou está de plantão), com botão para atender na hora --}}
@php
    $vAreas = [];
    if (auth()->check() && !request()->routeIs('video.sala') && auth()->user()->hasAnyRole(\App\Services\Plantao\PlantaoService::PERFIS_EQUIPE)) {
        try { $vAreas = app(\App\Services\Video\VideoService::class)->areasDe(auth()->user()); } catch (\Throwable $e) { $vAreas = []; }
    }
@endphp
@if ($vAreas)
    <div id="aviso-chamada" class="aviso-chamada" hidden role="alert" aria-live="assertive">
        <div class="aviso-chamada-icone"><i class="bi bi-telephone-inbound-fill"></i></div>
        <div class="aviso-chamada-texto">
            <strong id="aviso-chamada-titulo">Chamada por vídeo</strong>
            <div id="aviso-chamada-detalhe" class="small"></div>
        </div>
        <form method="POST" id="aviso-chamada-form" action="#">@csrf
            <button class="btn btn-light btn-sm fw-bold"><i class="bi bi-camera-video-fill"></i> Atender agora</button>
        </form>
        <a href="{{ route('video.painel') }}" class="btn btn-outline-light btn-sm">Ver fila</a>
        <button type="button" class="btn-close btn-close-white ms-1" id="aviso-chamada-fechar" title="Esconder até chegar outra chamada"></button>
    </div>
    <style>
        .aviso-chamada { position: fixed; right: 16px; bottom: 16px; z-index: 2000; max-width: 460px; display: flex; align-items: center; gap: 10px;
            background: #c62828; color: #fff; padding: 12px 14px; border-radius: 12px; box-shadow: 0 8px 30px rgba(0,0,0,.35); animation: avisoPulsa 1.2s infinite; }
        .aviso-chamada[hidden] { display: none; }
        .aviso-chamada-icone { font-size: 1.8rem; animation: avisoBalanca .6s infinite alternate; }
        @keyframes avisoPulsa { 0%,100% { box-shadow: 0 0 0 0 rgba(198,40,40,.7); } 50% { box-shadow: 0 0 0 14px rgba(198,40,40,0); } }
        @keyframes avisoBalanca { from { transform: rotate(-15deg); } to { transform: rotate(15deg); } }
        @media (max-width: 576px) { .aviso-chamada { left: 8px; right: 8px; bottom: 8px; max-width: none; flex-wrap: wrap; } }
    </style>
    <script>
        (function () {
            const caixa = document.getElementById('aviso-chamada'), titulo = document.getElementById('aviso-chamada-titulo'),
                detalhe = document.getElementById('aviso-chamada-detalhe'), form = document.getElementById('aviso-chamada-form');
            const nomes = @json(collect(\App\Models\Video\Sala::AREAS)->only($vAreas));
            const atender = @json(url('/videoatendimento')) + '/';
            let escondido = null, tituloOriginal = document.title, piscar = null, avisados = new Set();
            // O navegador do celular só libera som depois de um toque na página: o primeiro toque destrava a campainha
            // (e, se já houver alguém chamando, ela toca nessa hora)
            let som = null, esperandoSom = false;
            function ligarSom() { som ??= new (window.AudioContext || window.webkitAudioContext)(); return som.resume(); }
            ['pointerup', 'touchend', 'keydown'].forEach((ev) => document.addEventListener(ev, () => {
                try { if (!som || som.state !== 'running') ligarSom().catch(() => {}); } catch (e) {}
            }, { passive: true }));
            function toque() {
                if (esperandoSom) return;
                if (navigator.vibrate && navigator.userActivation?.hasBeenActive) navigator.vibrate([300, 150, 300]);
                esperandoSom = true;
                try { ligarSom().then(() => { esperandoSom = false; if (!caixa.hidden) campainha(som); }).catch(() => { esperandoSom = false; }); } catch (e) { esperandoSom = false; }
            }
            function campainha(c) {
                [0, .35].forEach(t => { const o = c.createOscillator(), g = c.createGain();
                    o.frequency.value = 880; o.connect(g); g.connect(c.destination); g.gain.setValueAtTime(.15, c.currentTime + t); g.gain.exponentialRampToValueAtTime(.001, c.currentTime + t + .3);
                    o.start(c.currentTime + t); o.stop(c.currentTime + t + .3); });
            }
            function mostrar(lista) {
                const p = lista[0];
                titulo.textContent = (lista.length > 1 ? lista.length + ' pessoas chamando' : p.nome + ' está chamando') + ' – ' + nomes[p.area];
                detalhe.textContent = (p.assunto ? p.assunto + ' · ' : '') + 'esperando há ' + p.espera + (lista.length > 1 ? ' · a mais antiga primeiro' : '');
                form.action = atender + encodeURIComponent(p.codigo) + '/atender';
                caixa.hidden = false;
                if (!piscar) { piscar = setInterval(() => { document.title = document.title === tituloOriginal ? '📞 Chamada!' : tituloOriginal; }, 1000); }
                if (!avisados.has(p.codigo)) { avisados.add(p.codigo); toque();
                    if ('Notification' in window && Notification.permission === 'granted' && document.hidden) { try { new Notification('ASPRA – chamada por vídeo', { body: titulo.textContent }); } catch (e) {} } }
            }
            function esconder() { caixa.hidden = true; if (piscar) { clearInterval(piscar); piscar = null; document.title = tituloOriginal; } }
            async function olhar() {
                try {
                    const r = await fetch(@json(route('video.fila')), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
                    if (!r.ok) return;
                    const d = await r.json(), lista = [];
                    Object.keys(d).forEach(a => (d[a] || []).forEach(p => lista.push(Object.assign({ area: a }, p))));
                    if (!lista.length) { esconder(); escondido = null; return; }
                    if (escondido && lista.every(p => escondido.has(p.codigo))) return;
                    mostrar(lista);
                } catch (e) {}
            }
            document.getElementById('aviso-chamada-fechar').addEventListener('click', () => { escondido = new Set([...avisados]); esconder(); });
            if ('Notification' in window && Notification.permission === 'default') { document.addEventListener('click', () => Notification.requestPermission().catch(() => {}), { once: true }); }
            olhar(); setInterval(olhar, 8000);
        })();
    </script>
@endif
