{{-- Aviso de chamada por vídeo: aparece e toca em qualquer tela até alguém atender. Para quem atende o setor (ou está de plantão),
     quando um associado entra na sala de espera; para o associado, quando a equipe o chama; e para os convidados com conta,
     quando a reunião por vídeo começa (toca por até 2 minutos e o botão continua) --}}
@php
    $vAreas = [];
    $vEquipe = auth()->check() && !request()->routeIs('video.sala') && auth()->user()->hasAnyRole(\App\Services\Plantao\PlantaoService::PERFIS_EQUIPE);
    $vPessoal = auth()->check() && !request()->routeIs('video.sala');
    $vReuniao = request()->routeIs('reuniao.sala') ? request()->route('reuniao')?->codigo : null;
    if ($vEquipe) {
        try { $vAreas = app(\App\Services\Video\VideoService::class)->areasDe(auth()->user()); } catch (\Throwable $e) { $vAreas = []; }
    }
@endphp
@if ($vPessoal)
    <div id="aviso-chamada" class="aviso-chamada" hidden role="alert" aria-live="assertive">
        <div class="aviso-chamada-icone"><i class="bi bi-telephone-inbound-fill"></i></div>
        <div class="aviso-chamada-texto">
            <strong id="aviso-chamada-titulo">Chamada por vídeo</strong>
            <div id="aviso-chamada-detalhe" class="small"></div>
        </div>
        <form method="POST" id="aviso-chamada-form" action="#">@csrf
            <button class="btn btn-light btn-sm fw-bold"><i class="bi bi-camera-video-fill"></i> Atender agora</button>
        </form>
        <a href="#" id="aviso-chamada-entrar" class="btn btn-light btn-sm fw-bold" hidden><i class="bi bi-camera-video-fill"></i> <span id="aviso-chamada-entrar-texto">Atender agora</span></a>
        @if ($vAreas)<a href="{{ route('video.painel') }}" id="aviso-chamada-fila" class="btn btn-outline-light btn-sm">Ver fila</a>@endif
        <button type="button" class="btn-close btn-close-white ms-1" id="aviso-chamada-fechar" title="Parar de tocar e esconder até chegar outra chamada" aria-label="Parar de tocar e esconder"></button>
    </div>
    <style>
        .aviso-chamada { position: fixed; right: 16px; bottom: 16px; z-index: 2000; max-width: 460px; display: flex; align-items: center; gap: 10px;
            background: #c62828; color: #fff; padding: 12px 14px; border-radius: 12px; box-shadow: 0 8px 30px rgba(0,0,0,.35); animation: avisoPulsa 1.2s infinite; }
        .aviso-chamada[hidden] { display: none; }
        .aviso-chamada-icone { font-size: 1.8rem; animation: avisoBalanca .6s infinite alternate; }
        @keyframes avisoPulsa { 0%,100% { box-shadow: 0 0 0 0 rgba(198,40,40,.7); } 50% { box-shadow: 0 0 0 14px rgba(198,40,40,0); } }
        @keyframes avisoBalanca { from { transform: rotate(-15deg); } to { transform: rotate(15deg); } }
        .aviso-chamada-quieta, .aviso-chamada-quieta .aviso-chamada-icone { animation: none; }
        @media (max-width: 576px) { .aviso-chamada { left: 8px; right: 8px; bottom: 8px; max-width: none; flex-wrap: wrap; } }
    </style>
    <script>
        (function () {
            const caixa = document.getElementById('aviso-chamada'), titulo = document.getElementById('aviso-chamada-titulo'),
                detalhe = document.getElementById('aviso-chamada-detalhe'), form = document.getElementById('aviso-chamada-form'),
                entrar = document.getElementById('aviso-chamada-entrar'), verFila = document.getElementById('aviso-chamada-fila');
            const nomes = @json(collect(\App\Models\Video\Sala::AREAS)->only($vAreas));
            const atender = @json(url('/videoatendimento')) + '/';
            const sala = @json(url('/video')) + '/', reuniao = @json(url('/reuniao')) + '/';
            const nesta = @json($vReuniao); // a reunião desta página não chama quem já está nela
            const textoEntrar = document.getElementById('aviso-chamada-entrar-texto');
            // Quem já está numa reunião por vídeo ouve um toque só; nas outras telas toca até alguém atender
            const repetir = @json(!request()->routeIs('reuniao.sala'));
            const fontes = [];
            fontes.push({ url: @json(route('video.para-mim')), minha: true, lista: [], falhas: 0 });
            @if ($vAreas) fontes.push({ url: @json(route('video.fila')), minha: false, lista: [], falhas: 0 }); @endif
            let piscar = null, tocando = null, ultimoUso = Date.now();
            const tituloOriginal = document.title, avisados = new Set(), guarda = 'aspra-chamadas-silenciadas', vez = 'aspra-ultima-campainha';
            // Guardado no navegador: vale para as outras abas e para as próximas páginas
            let silenciadas = [];
            function lerSilenciadas() { try { silenciadas = JSON.parse(localStorage.getItem(guarda)) || silenciadas; } catch (e) {} return silenciadas; }
            // Reunião: nem todo convidado vai entrar. Toca por 2 minutos desde que esta pessoa viu o aviso, contando as outras páginas
            const DURACAO_REUNIAO = 120000, guardaVistas = 'aspra-reunioes-vistas';
            let vistas = {}, naTela = [];
            function tocandoAinda(p) {
                try { vistas = Object.assign(vistas, JSON.parse(localStorage.getItem(guardaVistas))); } catch (e) {}
                if (!vistas[p.codigo]) {
                    vistas[p.codigo] = Date.now();
                    vistas = Object.fromEntries(Object.entries(vistas).slice(-50));
                    try { localStorage.setItem(guardaVistas, JSON.stringify(vistas)); } catch (e) {}
                }
                return Date.now() - vistas[p.codigo] < DURACAO_REUNIAO;
            }
            // O navegador do celular só libera som depois de um toque na página: o primeiro toque destrava a campainha
            // (e, se já houver alguém chamando, ela toca nessa hora)
            let som = null, esperandoSom = false;
            function ligarSom() { som ??= new (window.AudioContext || window.webkitAudioContext)(); return som.resume(); }
            ['pointerup', 'touchend', 'keydown'].forEach((ev) => document.addEventListener(ev, () => {
                ultimoUso = Date.now();
                try { if (!som || som.state !== 'running') ligarSom().catch(() => {}); } catch (e) {}
            }, { passive: true }));
            function toque() {
                if (esperandoSom) return;
                if (navigator.vibrate && navigator.userActivation?.hasBeenActive) navigator.vibrate([300, 150, 300]);
                esperandoSom = true;
                try { ligarSom().then(() => { esperandoSom = false; if (!caixa.hidden) campainha(som); }).catch(() => { esperandoSom = false; }); } catch (e) { esperandoSom = false; }
            }
            function campainha(c) {
                // Com o site aberto em várias abas, toca uma de cada vez
                try { const passou = Date.now() - Number(localStorage.getItem(vez) || 0); if (passou >= 0 && passou < 3500) return; localStorage.setItem(vez, Date.now()); } catch (e) {}
                [0, .35].forEach(t => { const o = c.createOscillator(), g = c.createGain();
                    o.frequency.value = 880; o.connect(g); g.connect(c.destination); g.gain.setValueAtTime(.15, c.currentTime + t); g.gain.exponentialRampToValueAtTime(.001, c.currentTime + t + .3);
                    o.start(c.currentTime + t); o.stop(c.currentTime + t + .3); });
            }
            function mostrar(lista, tocar = true) {
                const p = lista[0];
                naTela = lista.map(x => x.codigo);
                textoEntrar.textContent = p.area === 'reunioes' ? 'Entrar' : 'Atender agora';
                if (p.area === 'reunioes') {
                    titulo.textContent = p.titulo;
                    detalhe.textContent = 'Você foi convidado(a). Toque em Entrar para participar.';
                    entrar.href = reuniao + encodeURIComponent(p.codigo);
                } else if (p.minha) {
                    titulo.textContent = 'A ASPRA está chamando você – ' + p.setor;
                    detalhe.textContent = (p.nome || 'A equipe') + ' está esperando você no vídeo' + (p.assunto ? ' · ' + p.assunto : '');
                    entrar.href = sala + encodeURIComponent(p.codigo);
                } else {
                    titulo.textContent = (lista.length > 1 ? lista.length + ' pessoas chamando' : p.nome + ' está chamando') + ' – ' + nomes[p.area];
                    detalhe.textContent = (p.assunto ? p.assunto + ' · ' : '') + 'esperando há ' + p.espera + (lista.length > 1 ? ' · a mais antiga primeiro' : '');
                    form.action = atender + encodeURIComponent(p.codigo) + '/atender';
                }
                entrar.hidden = !p.minha; form.hidden = !!p.minha; if (verFila) verFila.hidden = !!p.minha;
                caixa.hidden = false; caixa.classList.toggle('aviso-chamada-quieta', !tocar);
                if (!tocar) { parar(); return; }
                if (!piscar) { piscar = setInterval(() => { document.title = document.title === tituloOriginal ? '📞 Chamada!' : tituloOriginal; }, 1000); }
                if (repetir && !tocando) { tocando = setInterval(toque, 4000); }
                if (!avisados.has(p.codigo)) { avisados.add(p.codigo); toque();
                    if (!p.minha && 'Notification' in window && Notification.permission === 'granted' && document.hidden) { try { new Notification('ASPRA – chamada por vídeo', { body: titulo.textContent }); } catch (e) {} } }
            }
            function parar() { clearInterval(tocando); tocando = null; if (piscar) { clearInterval(piscar); piscar = null; document.title = tituloOriginal; } }
            function esconder() { caixa.hidden = true; parar(); }
            async function consultar(f) {
                // Página parada há mais de 1 hora: deixa a sessão vencer sozinha, como antes (quem atende um setor continua recebendo)
                if (fontes.length === 1 && Date.now() - ultimoUso > 3600000) { f.lista = []; return; }
                try {
                    const r = await fetch(f.url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
                    if (!r.ok) throw new Error(r.status);
                    const d = await r.json();
                    f.lista = Object.keys(d).flatMap(a => (d[a] || []).map(p => Object.assign({ area: a, minha: f.minha }, p)));
                    f.falhas = 0;
                } catch (e) { if (++f.falhas >= 3) f.lista = []; } // sem resposta do sistema: não fica tocando à toa
            }
            async function olhar() {
                await Promise.all(fontes.map(consultar));
                lerSilenciadas();
                const minhas = fontes.flatMap(f => f.minha ? f.lista : []).filter(p => !silenciadas.includes(p.codigo) && p.codigo !== nesta);
                const chamadas = minhas.filter(p => p.area !== 'reunioes'), reunioes = minhas.filter(p => p.area === 'reunioes');
                const fila = fontes.flatMap(f => f.minha ? [] : f.lista), comecou = reunioes.find(tocandoAinda);
                // Quem está chamando esta pessoa vem antes da fila do setor; a reunião que já parou de tocar fica por último
                if (chamadas.length) mostrar(chamadas);
                else if (comecou) mostrar([comecou]);
                else if (fila.some(p => !silenciadas.includes(p.codigo))) mostrar(fila);
                else if (reunioes.length) mostrar([reunioes[0]], false);
                else esconder();
            }
            document.getElementById('aviso-chamada-fechar').addEventListener('click', () => {
                silenciadas = [...new Set([...lerSilenciadas(), ...naTela])].slice(-50);
                try { localStorage.setItem(guarda, JSON.stringify(silenciadas)); } catch (e) {}
                esconder();
            });
            form.addEventListener('submit', parar); entrar.addEventListener('click', parar);
            // Só para a equipe: o associado escolhe em Meus avisos
            if (@json((bool) $vAreas) && 'Notification' in window && Notification.permission === 'default') { document.addEventListener('click', () => Notification.requestPermission().catch(() => {}), { once: true }); }
            olhar(); setInterval(olhar, 8000);
        })();
    </script>
@endif
