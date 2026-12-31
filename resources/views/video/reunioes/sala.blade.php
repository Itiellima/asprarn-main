@extends('layouts.main')

@section('title', 'ASPRA-RN - Reunião por vídeo')

@section('content')
    @php $ampla = $reuniao->modo === 'ampla'; $linkAmpla = $reuniao->linkVideochamada(); $servidorProprio = $ampla && config('services.video.servidor_reunioes'); @endphp
    <style>
        #r-grade { display: grid; gap: 8px; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); }
        .r-tile { position: relative; background: #0b1d36; border-radius: 8px; overflow: hidden; aspect-ratio: 16/9; }
        .r-tile video { width: 100%; height: 100%; object-fit: cover; }
        .r-tile .r-nome { position: absolute; left: 8px; bottom: 6px; color: #fff; font-size: .85rem; background: rgba(0,0,0,.45); padding: 1px 8px; border-radius: 10px; }
        @media (max-width: 576px) { #r-grade { grid-template-columns: 1fr 1fr; gap: 4px; } .r-tile .r-nome { font-size: .7rem; } }
        .r-tile .r-estado { position: absolute; left: 50%; top: 10px; transform: translateX(-50%); width: max-content; max-width: 90%; text-align: center; color: #fff; font-size: .85rem; background: rgba(10,73,156,.85); padding: 4px 10px; border-radius: 8px; z-index: 2; }
        .r-tile .r-estado.r-falha { background: rgba(176,42,55,.9); }
        @media (max-width: 576px) { .r-tile .r-estado { font-size: .7rem; padding: 2px 6px; } }
        .r-tile.r-tela video { object-fit: contain; background: #000; }
        .r-tile.r-tela .r-nome::after { content: ' · mostrando a tela'; }
        .r-tile .r-sem { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; color: #9fb3d1; font-size: 2.5rem; }
    </style>
    <div class="container-fluid py-3" style="max-width: 1400px" id="rsala"
         data-eu="{{ $p->id }}" data-estado="{{ route('reuniao.estado', $reuniao->codigo) }}" data-sinal="{{ route('reuniao.sinal', $reuniao->codigo) }}"
         data-sair="{{ route('reuniao.sair', $reuniao->codigo) }}" data-votar="{{ route('reuniao.votar', [$reuniao->codigo, 0]) }}" data-resp-gravacao="{{ route('reuniao.gravacao', $reuniao->codigo) }}"
         data-ultimo="{{ $ultimoSinal }}" data-modo="{{ $reuniao->modo }}"
         @if ($gestor) data-admitir="{{ route('reunioes.admitir', [$reuniao, 0]) }}" data-votacao="{{ route('reunioes.votacoes.store', $reuniao) }}" data-encerrar-votacao="{{ route('reunioes.votacoes.encerrar', [$reuniao, 0]) }}"
            data-gravar="{{ route('reunioes.gravar', $reuniao) }}" data-pedaco="{{ route('reunioes.pedaco', $reuniao) }}" data-parar="{{ route('reunioes.parar', $reuniao) }}" @endif>
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
            <div>
                <h4 class="mb-0"><i class="bi bi-camera-video"></i> {{ $reuniao->titulo }}</h4>
                <div class="small text-muted">{{ \App\Models\Reuniao\Reuniao::TIPOS[$reuniao->tipo] }} · você: {{ $p->nomeExibido() }}
                    @auth · <a href="{{ route('reunioes.index') }}" target="_blank">Reuniões por vídeo</a>@endauth</div>
            </div>
            <div class="d-flex gap-2 align-items-center">
                <span class="badge text-bg-danger d-none" id="r-gravando"><i class="bi bi-record-circle"></i> Gravando</span>
                <span class="badge text-bg-secondary" id="r-pessoas"></span>
            </div>
        </div>

        <div id="r-espera" class="card shadow-sm text-center p-4 mb-3 d-none">
            <div style="font-size:3rem;color:#0a499c"><i class="bi bi-hourglass-split"></i></div>
            <h4>Você está na sala de espera</h4>
            <p class="mb-1">Quem organiza a reunião já foi avisado e vai aceitar a sua entrada.</p>
            <p class="text-muted small">Deixe esta página aberta. Quando for aceito(a), a reunião começa aqui mesmo.</p>
        </div>
        <div id="r-aguardando" class="alert alert-info d-none">Aguardando quem organiza abrir a reunião. Deixe esta página aberta.</div>

        <div id="r-consentimento" class="alert alert-warning d-none">
            <b>Quem organiza pediu para gravar esta reunião.</b> A gravação só acontece se <b>todos</b> os presentes concordarem. Ela fica guardada no sistema da ASPRA e só quem organiza a reunião pode assistir.
            <div class="mt-2 d-flex gap-2"><button class="btn btn-sm btn-success" id="r-aceito">Concordo com a gravação</button><button class="btn btn-sm btn-outline-secondary" id="r-recuso">Não concordo</button></div>
        </div>
        <div id="r-resposta-gravacao" class="alert alert-success small py-2 d-none"></div>

        <div class="row g-3" id="r-reuniao">
            <div class="col-lg-8">
                @if ($ampla)
                    <div class="card shadow-sm mb-2">
                        <div class="card-body">
                            @if ($servidorProprio)
                                <iframe src="{{ $linkAmpla }}" allow="camera; microphone; fullscreen; display-capture; autoplay" style="width:100%;aspect-ratio:16/9;border:0;border-radius:8px"></iframe>
                            @else
                                <h5><i class="bi bi-people"></i> Reunião ampla</h5>
                                <p class="mb-2">O vídeo desta reunião acontece na videochamada abaixo. <b>Deixe esta página do sistema aberta</b> em outra aba: é por aqui que a sua presença é registrada e que você vota.</p>
                                <a href="{{ $linkAmpla }}" target="_blank" rel="noopener" class="btn btn-success btn-lg"><i class="bi bi-box-arrow-up-right"></i> Abrir a videochamada</a>
                            @endif
                        </div>
                    </div>
                @else
                    <button type="button" id="r-ouvir" class="btn btn-warning btn-lg w-100 mb-2 d-none"><i class="bi bi-volume-up-fill"></i> Tocar para ouvir</button>
                    <div id="r-grade"></div>
                    <div id="r-sem-camera" class="alert alert-warning small py-2 mt-2 mb-0 d-none" role="status"></div>
                    <div id="r-falha-gravacao" class="alert alert-danger small py-2 mt-2 mb-0 d-none" role="alert">Um trecho da gravação não foi salvo. Pare a gravação e peça de novo.</div>
                    <div class="d-flex flex-wrap justify-content-center gap-2 mt-2">
                        <button class="btn btn-outline-primary" id="r-mic"><i class="bi bi-mic"></i> Microfone</button>
                        <button class="btn btn-outline-primary" id="r-cam"><i class="bi bi-camera-video"></i> Câmera</button>
                        <button class="btn btn-outline-warning" id="r-fraca" title="Desliga o seu vídeo e mantém só a voz"><i class="bi bi-reception-1"></i> Internet fraca: só áudio</button>
                        <button class="btn btn-outline-primary d-none" id="r-tela" title="Mostra para os outros a tela do seu computador, uma janela ou uma aba"><i class="bi bi-display"></i> Compartilhar tela</button>
                        @if ($gestor && $reuniao->gravacao_permitida)<button class="btn btn-outline-danger" id="r-gravar"><i class="bi bi-record-circle"></i> Pedir para gravar</button>@endif
                    </div>
                @endif
                <div class="d-flex justify-content-center gap-2 mt-2">
                    <form method="POST" action="{{ route('reuniao.sair', $reuniao->codigo) }}">@csrf<button class="btn btn-danger"><i class="bi bi-telephone-x"></i> Sair da reunião</button></form>
                    @if ($gestor)
                        <form method="POST" action="{{ route('reunioes.encerrar', $reuniao) }}" onsubmit="return confirm('Encerrar a reunião para todos?')">@csrf<button class="btn btn-outline-danger">Encerrar para todos</button></form>
                    @endif
                </div>
            </div>
            <div class="col-lg-4">
                @if ($gestor)
                    <div class="card shadow-sm mb-2 border-warning">
                        <div class="card-header bg-warning-subtle"><b><i class="bi bi-door-open"></i> Sala de espera</b></div>
                        <div class="card-body small" id="r-lista-espera"><span class="text-muted">Ninguém aguardando.</span></div>
                    </div>
                @endif
                <div class="card shadow-sm mb-2 {{ $reuniao->privada() ? 'd-none' : '' }}">
                    <div class="card-header"><b><i class="bi bi-check2-square"></i> Votação</b></div>
                    <div class="card-body small" id="r-votacoes"><span class="text-muted">Nenhuma votação aberta.</span></div>
                    @if ($gestor && !$reuniao->privada())
                        <div class="card-footer">
                            <details><summary class="small fw-semibold">Abrir uma votação</summary>
                                <form id="r-form-votacao" class="mt-2">
                                    <input name="pergunta" class="form-control form-control-sm mb-1" required maxlength="500" placeholder="Ex.: Todos concordam com os termos do acordo?">
                                    <textarea name="opcoes" class="form-control form-control-sm mb-1" rows="3" required>Concordo&#10;Não concordo&#10;Abstenção</textarea>
                                    <select name="modo" class="form-select form-select-sm mb-1"><option value="nominal">Nominal (registra o voto de cada um)</option><option value="secreto">Secreta (registra só quem votou)</option></select>
                                    <button class="btn btn-sm btn-primary w-100">Abrir votação agora</button>
                                </form>
                            </details>
                        </div>
                    @endif
                </div>
                <div class="card shadow-sm mb-2">
                    <div class="card-header"><b><i class="bi bi-people"></i> Na reunião</b></div>
                    <ul class="list-group list-group-flush small" id="r-lista-presentes"></ul>
                </div>
                @if ($gestor && !$reuniao->privada())<a href="{{ route('reunioes.show', $reuniao) }}" target="_blank" class="small"><i class="bi bi-journal-text"></i> Convidar mais pessoas e escrever a ata (abre em outra aba)</a>@endif
                @if ($reuniao->privada())
                    <div class="small text-muted mt-2"><i class="bi bi-shield-lock"></i> Atendimento privado: só você e o profissional. A ASPRA não tem acesso ao conteúdo e nada é gravado.</div>
                @else
                    <div class="small text-muted mt-2"><i class="bi bi-shield-check"></i> Sua presença está sendo registrada pelo sistema da ASPRA.</div>
                @endif
            </div>
        </div>
    </div>

<script>
(function () {
    const raiz = document.getElementById('rsala'), D = raiz.dataset, EU = parseInt(D.eu, 10), SISTEMA = D.modo === 'sistema', GESTOR = !!D.admitir;
    const CSRF = '{{ csrf_token() }}', ICE = @json($ice);
    const $ = (id) => document.getElementById(id);
    const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    let ultimo = parseInt(D.ultimo, 10) || 0, local = null, anunciado = false, timer = null, fraca = false, fim = false;
    let telaTrack = null, telaSemCamera = false; const compartilhando = new Set();
    const pares = new Map(); // id do participante -> {pc, tile, fila, remoto, criado, nome}
    window.__pares = pares; // para diagnóstico pelo console do navegador
    let gravador = null, gravando = false, ctxAudio = null, destino = null, desenho = null, estadoGravacao = 'nao';

    const post = (url, dados, json = true) => fetch(url, {method: 'POST', credentials: 'same-origin',
        headers: json ? {'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, Accept: 'application/json'} : {'X-CSRF-TOKEN': CSRF, Accept: 'application/json'},
        body: json ? JSON.stringify(dados || {}) : dados});
    const sinal = (tipo, para, dados) => post(D.sinal, {tipo, para: para || null, dados: dados === undefined ? null : JSON.stringify(dados)});

    // ------------------------------------------------ câmera e microfone
    // Liga a câmera logo ao abrir a página (inclusive na sala de espera), para a chamada começar sem demora
    let pedindoMidia = null;
    function midia() { return local ? Promise.resolve(local) : (pedindoMidia ??= obterMidia().finally(() => { pedindoMidia = null; })); }
    function avisarSemCamera(erro) {
        const motivo = erro.name === 'NotAllowedError' ? 'A câmera não foi liberada no navegador' : (erro.name === 'NotReadableError' ? 'A câmera está sendo usada por outro programa' : 'Câmera não encontrada neste aparelho');
        $('r-sem-camera').textContent = motivo + ': a outra pessoa só vai ouvir você. Se corrigir, recarregue a página.'; $('r-sem-camera').classList.remove('d-none');
    }

    async function obterMidia() {
        if (local) return local;
        const video = {width: {ideal: 640, max: 640}, height: {ideal: 360, max: 360}, frameRate: {ideal: 15, max: 15}};
        try { local = await navigator.mediaDevices.getUserMedia({audio: {echoCancellation: true, noiseSuppression: true, autoGainControl: true}, video}); }
        catch (e) {
            try { local = await navigator.mediaDevices.getUserMedia({audio: true, video: false}); if ($('r-cam')) $('r-cam').disabled = true; avisarSemCamera(e); }
            catch (e2) { alert('Não foi possível usar o microfone. Libere a permissão do navegador e recarregue a página.'); throw e2; }
        }
        const t = tile(EU, 'Você'); t.querySelector('video').srcObject = local; t.querySelector('video').muted = true;
        if (local.getVideoTracks().length) t.querySelector('.r-sem').classList.add('d-none');
        return local;
    }

    function tile(id, nome) {
        let t = document.getElementById('tile-' + id);
        if (!t) {
            t = document.createElement('div'); t.className = 'r-tile'; t.id = 'tile-' + id;
            t.innerHTML = '<div class="r-sem"><i class="bi bi-person-circle"></i></div><video autoplay playsinline></video><span class="r-nome"></span><span class="r-estado d-none" role="status"></span>';
            if (id === EU) $('r-grade').prepend(t); else $('r-grade').appendChild(t);
        }
        if (id !== EU) t.classList.toggle('r-tela', compartilhando.has(id));
        t.querySelector('.r-nome').textContent = nome;
        return t;
    }

    // ------------------------------------------------ conexões (cada par conecta direto; quem tem o número menor chama)
    // Aviso no quadro da pessoa enquanto a imagem dela não chega (antes ficava só a tela escura)
    function estado(p, texto, falha) {
        const el = p.tile.querySelector('.r-estado'); if (!el) return;
        el.classList.toggle('d-none', !texto); el.classList.toggle('r-falha', !!falha); if (texto) el.textContent = texto;
    }

    function fechar(id) {
        const p = pares.get(id); if (!p) return;
        clearTimeout(p.demora);
        try { p.pc.close(); } catch (e) {}
        p.tile.remove(); pares.delete(id);
    }

    async function limitarBanda(pc) {
        const n = Math.max(1, pares.size);
        for (const s of pc.getSenders()) {
            if (!s.track || s.track.kind !== 'video') continue;
            const prm = s.getParameters(); if (!prm.encodings || !prm.encodings.length) prm.encodings = [{}];
            prm.encodings[0].maxBitrate = fraca ? 50000 : Math.round((telaTrack ? 900000 : 600000) / n); prm.encodings[0].maxFramerate = fraca ? 5 : (telaTrack ? 8 : 15);
            try { await s.setParameters(prm); } catch (e) {}
        }
    }

    // O navegador pode segurar o som até a pessoa tocar na tela: nesse caso aparece o botão "Tocar para ouvir"
    const semSom = new Set();
    function ouvir() {
        pares.forEach((p, id) => {
            const v = p.tile.querySelector('video'); if (!v.srcObject) return;
            const mostrar = () => $('r-ouvir').classList.toggle('d-none', ![...semSom].some((x) => pares.has(x)));
            v.play().then(() => { semSom.delete(id); mostrar(); }).catch((e) => { if (e.name === 'NotAllowedError') { semSom.add(id); mostrar(); } });
        });
    }
    if ($('r-ouvir')) $('r-ouvir').onclick = ouvir;

    function novoPar(id, nome) {
        fechar(id);
        const pc = new RTCPeerConnection({iceServers: ICE});
        const p = {pc, tile: tile(id, nome), fila: [], remoto: false, criado: Date.now(), nome, lote: [], tLote: null};
        pares.set(id, p);
        // Candidatos de conexão vão em lotes (menos pedidos ao servidor)
        pc.onicecandidate = (e) => {
            if (e.candidate) p.lote.push(e.candidate);
            clearTimeout(p.tLote); p.tLote = setTimeout(() => { if (p.lote.length) { sinal('ice', id, p.lote); p.lote = []; } }, e.candidate ? 300 : 0);
        };
        pc.ontrack = (e) => { p.tile.querySelector('video').srcObject = e.streams[0]; ouvir(); if (e.track.kind === 'video') p.tile.querySelector('.r-sem').classList.add('d-none'); if (gravando && e.track.kind === 'audio') ligarAudio(e.streams[0]); };
        estado(p, 'Ligando…');
        p.demora = setTimeout(() => { if (pares.get(id) === p && pc.connectionState !== 'connected') estado(p, 'A ligação está demorando. Se não aparecer, saia e entre de novo.', true); }, 15000);
        pc.onconnectionstatechange = () => {
            const st = pc.connectionState;
            if (st === 'connected') { clearTimeout(p.demora); estado(p, null); pares.forEach((x) => limitarBanda(x.pc)); }
            if (st === 'connecting') estado(p, 'Ligando…');
            if (st === 'disconnected') estado(p, 'A ligação caiu. Tentando religar…', true);
            if (st === 'failed') estado(p, 'Não foi possível ligar. Tentando de novo…', true);
            if (st === 'failed') setTimeout(() => { if (pares.get(id) === p) { if (EU < id) chamar(id, nome); else sinal('pronto', id); } }, 1500);
        };
        local.getTracks().forEach((t) => pc.addTrack(t, local));
        // Se esta pessoa está compartilhando a tela, quem chega (ou religa) já recebe a tela no lugar da câmera
        if (telaTrack && !telaSemCamera) { const s = videoSender(pc); if (s) s.replaceTrack(telaTrack); }
        if (telaTrack) sinal('tela', id, {on: true});
        return p;
    }

    async function chamar(id, nome) {
        const p = novoPar(id, nome);
        // Sem câmera própria, ainda pede o vídeo do outro lado: a resposta não pode incluir vídeo se a oferta só tiver áudio
        if (!local.getVideoTracks().length) p.pc.addTransceiver('video', {direction: 'recvonly'});
        const oferta = await p.pc.createOffer(); await p.pc.setLocalDescription(oferta);
        sinal('oferta', id, p.pc.localDescription);
    }

    async function aplicarFila(p) { p.remoto = true; for (const c of p.fila) { try { await p.pc.addIceCandidate(c); } catch (e) {} } p.fila = []; }

    // Cada sinal é tratado à parte: se um der erro, os seguintes do mesmo lote não se perdem
    async function tratar(sinais, nomes) {
        for (const s of sinais) { try { await tratarUm(s, nomes); } catch (e) { console.warn('sinal', s.tipo, e); } }
    }

    async function tratarUm(s, nomes) {
        {
            const de = s.de_id, dados = s.dados ? JSON.parse(s.dados) : null, nome = nomes[de] || 'Participante';
            if (s.tipo === 'sair') { fechar(de); compartilhando.delete(de); return; }
            if (s.tipo === 'tela') {
                if (dados && dados.on) compartilhando.add(de); else compartilhando.delete(de);
                const t = document.getElementById('tile-' + de); if (t) t.classList.toggle('r-tela', compartilhando.has(de));
                return;
            }
            if (!SISTEMA || !local) return;
            if (s.tipo === 'pronto' && de > EU) {
                const p = pares.get(de);
                if (!p || Date.now() - p.criado > 3000) await chamar(de, nome); // página recarregada do outro lado
            } else if (s.tipo === 'oferta') {
                const p = novoPar(de, nome);
                await p.pc.setRemoteDescription(dados); await aplicarFila(p);
                const resp = await p.pc.createAnswer(); await p.pc.setLocalDescription(resp);
                sinal('resposta', de, p.pc.localDescription);
            } else if (s.tipo === 'resposta' && pares.get(de)) {
                const p = pares.get(de); try { await p.pc.setRemoteDescription(dados); await aplicarFila(p); } catch (e) {}
            } else if (s.tipo === 'ice' && pares.get(de)) {
                const p = pares.get(de);
                for (const c of (Array.isArray(dados) ? dados : [dados])) { if (p.remoto) { try { await p.pc.addIceCandidate(c); } catch (e) {} } else p.fila.push(c); }
            }
        }
    }

    // ------------------------------------------------ estado da reunião (a cada 2 segundos)
    let rodando = false;
    function logo() { clearTimeout(timer); timer = setTimeout(ciclo, 150); }
    async function ciclo() {
        if (rodando) return; rodando = true;
        try {
            const r = await fetch(D.estado + '?depois=' + ultimo, {credentials: 'same-origin', headers: {Accept: 'application/json'}});
            if (r.status === 403) { location.reload(); return; }
            if (r.ok) await aplicar(await r.json());
        } catch (e) {}
        rodando = false;
        if (!fim) { clearTimeout(timer); timer = setTimeout(ciclo, 2000); }
    }

    async function aplicar(e) {
        if (['encerrada', 'cancelada'].includes(e.status) || ['removido', 'recusado'].includes(e.eu.status)) { fim = true; encerrarTudo(); await parando; location.reload(); return; }
        const espera = e.eu.status === 'espera', dentro = e.eu.status === 'admitido' && e.status === 'aberta';
        $('r-espera').classList.toggle('d-none', !espera);
        $('r-aguardando').classList.toggle('d-none', !(e.eu.status === 'admitido' && e.status === 'agendada'));
        $('r-reuniao').classList.toggle('d-none', espera);
        $('r-pessoas').textContent = e.participantes.length + ' na reunião';
        $('r-gravando').classList.toggle('d-none', e.gravacao !== 'gravando');
        // Depois de responder, não mostra de novo o mesmo pedido (uma consulta antiga podia trazê-lo de volta)
        if (e.gravacao !== 'pedida') respondiGravacao = false;
        $('r-consentimento').classList.toggle('d-none', !e.pedido_gravacao || respondiGravacao);
        if (e.gravacao === 'gravando' && !$('r-resposta-gravacao').classList.contains('d-none')) $('r-resposta-gravacao').textContent = 'Todos concordaram: a reunião está sendo gravada.';
        const nomes = {}; e.participantes.forEach((p) => { nomes[p.id] = p.nome; });
        $('r-lista-presentes').innerHTML = e.participantes.map((p) => '<li class="list-group-item py-1">' + esc(p.nome) + (p.id === EU ? ' (você)' : '') + (p.papel === 'organizador' ? ' <span class="badge text-bg-primary">organiza</span>' : '') + '</li>').join('');

        if (dentro && SISTEMA) {
            await midia();
            if (!anunciado) { anunciado = true; sinal('pronto'); }
            for (const p of e.participantes) {
                if (p.id === EU) continue;
                if (!pares.has(p.id) && EU < p.id) await chamar(p.id, p.nome);
                else if (pares.has(p.id)) pares.get(p.id).tile.querySelector('.r-nome').textContent = p.nome;
            }
            for (const id of [...pares.keys()]) if (!nomes[id]) fechar(id);
        }
        if (e.sinais.length) { ultimo = e.sinais[e.sinais.length - 1].id; await tratar(e.sinais, nomes); }

        mostrarVotacoes(e.votacoes);
        if (GESTOR) { mostrarEspera(e.espera || []); controleGravacao(e); }
    }

    // ------------------------------------------------ votação
    function mostrarVotacoes(lista) {
        const box = $('r-votacoes');
        if (!lista.length) { box.innerHTML = '<span class="text-muted">Nenhuma votação aberta.</span>'; return; }
        const chave = JSON.stringify(lista); if (box.dataset.chave === chave) return; box.dataset.chave = chave;
        box.innerHTML = lista.map((v) => '<div class="border rounded p-2 mb-2"><b>' + esc(v.pergunta) + '</b> <span class="text-muted">(' + (v.modo === 'secreto' ? 'secreta' : 'nominal') + ')</span>'
            + (v.votei ? '<div class="text-success mt-1"><i class="bi bi-check-circle"></i> Seu voto foi registrado. Código: <b class="font-monospace">' + esc(v.votei) + '</b></div>'
                : '<div class="d-flex flex-wrap gap-1 mt-1">' + v.opcoes.map((o) => '<button class="btn btn-sm btn-outline-primary r-voto" data-v="' + v.id + '" data-o="' + esc(o) + '">' + esc(o) + '</button>').join('') + '</div>')
            + (GESTOR ? '<div class="text-end mt-1"><button class="btn btn-sm btn-link p-0 r-encerrar-votacao" data-v="' + v.id + '">encerrar votação</button></div>' : '') + '</div>').join('');
        box.querySelectorAll('.r-voto').forEach((b) => b.onclick = async () => {
            if (!confirm('Confirmar o voto "' + b.dataset.o + '"? Depois de registrado, não pode ser mudado.')) return;
            const r = await post(D.votar.replace(/\/0$/, '/' + b.dataset.v), {opcao: b.dataset.o});
            const j = await r.json(); if (!r.ok) alert(j.erro || 'Não foi possível votar.'); box.dataset.chave = ''; logo();
        });
        box.querySelectorAll('.r-encerrar-votacao').forEach((b) => b.onclick = async () => {
            if (!confirm('Encerrar esta votação?')) return; await post(D.encerrarVotacao.replace(/\/0\/encerrar$/, '/' + b.dataset.v + '/encerrar')); box.dataset.chave = ''; logo();
        });
    }

    // ------------------------------------------------ quem organiza: sala de espera e gravação
    function mostrarEspera(lista) {
        const box = $('r-lista-espera'); const chave = JSON.stringify(lista); if (box.dataset.chave === chave) return; box.dataset.chave = chave;
        if (!lista.length) { box.innerHTML = '<span class="text-muted">Ninguém aguardando.</span>'; return; }
        box.innerHTML = lista.map((p) => '<div class="border rounded p-2 mb-2"><b>' + esc(p.nome) + '</b><div class="text-muted">CPF ' + esc(p.cpf) + (p.cpf_confere ? ' <span class="text-success">(confere com o convite)</span>' : '')
            + (p.convite && p.convite !== p.nome ? '<br>convite em nome de ' + esc(p.convite) : '') + '</div>'
            + '<div class="d-flex gap-1 mt-1"><button class="btn btn-sm btn-success r-admitir" data-p="' + p.id + '">Aceitar</button><button class="btn btn-sm btn-outline-danger r-recusar" data-p="' + p.id + '">Recusar</button></div></div>').join('');
        const acao = async (id, a) => { const r = await post(D.admitir.replace(/\/0\/admitir$/, '/' + id + '/admitir'), {acao: a}); const j = await r.json(); if (!r.ok) alert(j.erro || 'Não foi possível.'); box.dataset.chave = ''; logo(); };
        box.querySelectorAll('.r-admitir').forEach((b) => b.onclick = () => acao(b.dataset.p, 'aceitar'));
        box.querySelectorAll('.r-recusar').forEach((b) => b.onclick = () => { if (confirm('Recusar a entrada desta pessoa?')) acao(b.dataset.p, 'recusar'); });
    }

    function controleGravacao(e) {
        const b = $('r-gravar'); if (!b) return;
        estadoGravacao = e.gravacao;
        if (parando) { b.disabled = true; b.innerHTML = 'Salvando a gravação…'; }
        else if (e.gravacao === 'pedida') {
            const faltam = (e.consentimentos || []).filter((c) => c.aceitou !== true).map((c) => c.nome);
            b.disabled = true; b.innerHTML = 'Aguardando concordância' + (faltam.length ? ': ' + esc(faltam.join(', ')) : '…');
        } else if (e.gravacao === 'recusada') { b.disabled = false; b.innerHTML = '<i class="bi bi-record-circle"></i> Alguém não concordou. Pedir de novo'; }
        else if (e.gravacao === 'gravando') { b.disabled = false; b.innerHTML = '<i class="bi bi-stop-circle"></i> Parar gravação'; if (!gravando && e.grava_aqui) iniciarGravacao(); }
        else if (e.gravacao === 'gravada') { b.disabled = false; b.innerHTML = '<i class="bi bi-record-circle"></i> Gravar de novo (novo pedido)'; }
        else { b.disabled = false; b.innerHTML = '<i class="bi bi-record-circle"></i> Pedir para gravar'; }
        if (e.gravacao !== 'gravando' && gravando) pararGravacao();
    }

    function ligarAudio(stream) { if (ctxAudio && destino && stream.getAudioTracks().length) { try { ctxAudio.createMediaStreamSource(stream).connect(destino); } catch (e) {} } }

    function iniciarGravacao() {
        if (!window.MediaRecorder || !local) return;
        inicioSalvo = false; $('r-falha-gravacao').classList.add('d-none');
        const tela = document.createElement('canvas'); tela.width = 960; tela.height = 540; const g = tela.getContext('2d');
        ctxAudio = new AudioContext(); destino = ctxAudio.createMediaStreamDestination();
        ligarAudio(local); pares.forEach((p) => { const s = p.tile.querySelector('video').srcObject; if (s) ligarAudio(s); });
        desenho = setInterval(() => {
            const videos = [...document.querySelectorAll('#r-grade .r-tile')]; const n = videos.length || 1;
            const col = Math.ceil(Math.sqrt(n)), lin = Math.ceil(n / col), w = tela.width / col, h = tela.height / lin;
            g.fillStyle = '#0b1d36'; g.fillRect(0, 0, tela.width, tela.height);
            videos.forEach((t, i) => {
                const v = t.querySelector('video'), x = (i % col) * w, y = Math.floor(i / col) * h;
                try { if (v.videoWidth) g.drawImage(v, x + 2, y + 2, w - 4, h - 4); } catch (err) {}
                g.fillStyle = 'rgba(0,0,0,.5)'; g.fillRect(x + 6, y + h - 28, Math.min(w - 12, 220), 22); g.fillStyle = '#fff'; g.font = '15px sans-serif';
                g.fillText(t.querySelector('.r-nome').textContent, x + 12, y + h - 12);
            });
        }, 100);
        const faixas = [...tela.captureStream(10).getVideoTracks(), ...destino.stream.getAudioTracks()];
        const tipo = ['video/webm;codecs=vp8,opus', 'video/webm'].find((t) => MediaRecorder.isTypeSupported(t));
        gravador = new MediaRecorder(new MediaStream(faixas), {mimeType: tipo, videoBitsPerSecond: 500000, audioBitsPerSecond: 48000});
        gravador.ondataavailable = (ev) => { if (ev.data && ev.data.size) enviarTrecho(ev.data); };
        gravador.start(10000); gravando = true;
    }

    // Os trechos vão um de cada vez, na ordem; o primeiro de cada gravação avisa o servidor de que é outra
    let envios = Promise.resolve(), inicioSalvo = false, parando = null;
    function enviarTrecho(blob) {
        const falhou = () => $('r-falha-gravacao').classList.remove('d-none');
        envios = envios.then(async () => {
            const f = new FormData(); f.append('pedaco', blob, 'pedaco.webm'); if (!inicioSalvo) f.append('inicio', '1');
            const r = await post(D.pedaco, f, false); if (r.ok) inicioSalvo = true; else falhou();
        }).catch(falhou);
    }
    /** Só termina depois que o trecho final chegou ao servidor */
    function pararGravacao() {
        if (parando) return parando;
        if (!gravando) return Promise.resolve();
        gravando = false;
        const fim = gravador.state === 'inactive' ? Promise.resolve() : new Promise((ok) => { gravador.onstop = ok; gravador.stop(); });
        clearInterval(desenho); fim.then(() => { if (ctxAudio) { ctxAudio.close(); ctxAudio = null; destino = null; } });
        parando = fim.then(() => envios).then(() => post(D.parar)).catch(() => {}).then(() => { parando = null; });
        return parando;
    }
    // Encerrar ou sair com a gravação ligada: primeiro salva o trecho final
    raiz.querySelectorAll('form[method="POST"]').forEach((f) => f.addEventListener('submit', async (ev) => {
        if (ev.defaultPrevented || (!gravando && !parando)) return;
        ev.preventDefault();
        const b = f.querySelector('button'); b.disabled = true; b.textContent = 'Salvando a gravação…';
        await Promise.race([pararGravacao(), new Promise((ok) => setTimeout(ok, 15000))]);
        f.submit();
    }));

    // ------------------------------------------------ compartilhar a tela (só no computador; celular não permite pelo navegador)
    function videoSender(pc) { return pc.getSenders().find((x) => x.track && x.track.kind === 'video'); }
    function religarTodos() { pares.forEach((p, id) => { if (EU < id) chamar(id, p.nome); else sinal('pronto', id); }); }
    function botaoTela() {
        const b = $('r-tela'); if (!b) return;
        b.classList.toggle('btn-primary', !!telaTrack); b.classList.toggle('btn-outline-primary', !telaTrack);
        b.innerHTML = telaTrack ? '<i class="bi bi-display"></i> Parar de compartilhar' : '<i class="bi bi-display"></i> Compartilhar tela';
    }
    async function compartilharTela() {
        if (telaTrack) return pararTela();
        if (!local) return;
        let tela;
        try { tela = await navigator.mediaDevices.getDisplayMedia({video: {frameRate: {ideal: 8, max: 10}, width: {max: 1920}, height: {max: 1080}}, audio: false}); }
        catch (e) { return; } // a pessoa desistiu na janela do navegador
        if (fim) { tela.getTracks().forEach((t) => t.stop()); return; } // acabou enquanto a pessoa escolhia
        telaTrack = tela.getVideoTracks()[0]; try { telaTrack.contentHint = 'detail'; } catch (e) {}
        telaTrack.onended = () => pararTela(); // botão "Parar compartilhamento" do próprio navegador
        telaSemCamera = !local.getVideoTracks().length;
        if (telaSemCamera) { local.addTrack(telaTrack); religarTodos(); } // sem câmera, a ligação precisa ser refeita para levar vídeo
        else pares.forEach((p) => { const x = videoSender(p.pc); if (x) x.replaceTrack(telaTrack); });
        const t = tile(EU, 'Você'); t.querySelector('video').srcObject = new MediaStream([telaTrack]); t.classList.add('r-tela'); t.querySelector('.r-sem').classList.add('d-none');
        sinal('tela', null, {on: true}); botaoTela(); pares.forEach((p) => limitarBanda(p.pc));
    }
    function pararTela() {
        if (!telaTrack) return;
        const tt = telaTrack; telaTrack = null; tt.onended = null; tt.stop();
        if (telaSemCamera) { local.removeTrack(tt); religarTodos(); }
        else { const cam = local.getVideoTracks()[0]; pares.forEach((p) => { const x = videoSender(p.pc); if (x) x.replaceTrack(cam || null); }); }
        telaSemCamera = false;
        const t = tile(EU, 'Você'); t.querySelector('video').srcObject = local; t.classList.remove('r-tela');
        if (!local.getVideoTracks().length) t.querySelector('.r-sem').classList.remove('d-none');
        if (!fim) sinal('tela', null, {on: false});
        botaoTela(); pares.forEach((p) => limitarBanda(p.pc));
    }

    function encerrarTudo() {
        clearTimeout(timer); pararGravacao(); if (telaTrack) { telaTrack.onended = null; telaTrack.stop(); telaTrack = null; }
        pares.forEach((p, id) => fechar(id)); if (local) local.getTracks().forEach((t) => t.stop());
    }

    // ------------------------------------------------ botões
    if (SISTEMA) {
        $('r-mic').onclick = () => { if (!local) return; const t = local.getAudioTracks()[0]; if (t) { t.enabled = !t.enabled; $('r-mic').classList.toggle('btn-danger', !t.enabled); $('r-mic').innerHTML = t.enabled ? '<i class="bi bi-mic"></i> Microfone' : '<i class="bi bi-mic-mute"></i> Mudo'; } };
        $('r-cam').onclick = () => { if (!local) return; const t = local.getVideoTracks()[0]; if (t) { t.enabled = !t.enabled; $('r-cam').classList.toggle('btn-danger', !t.enabled); } };
        $('r-fraca').onclick = () => {
            fraca = !fraca; if (fraca) pararTela(); $('r-tela').disabled = fraca; // só áudio: a tela também para
            const t = local && local.getVideoTracks()[0]; if (t) t.enabled = !fraca;
            $('r-fraca').classList.toggle('btn-warning', fraca); $('r-fraca').innerHTML = fraca ? '<i class="bi bi-reception-4"></i> Voltar o vídeo' : '<i class="bi bi-reception-1"></i> Internet fraca: só áudio';
            pares.forEach((p) => limitarBanda(p.pc));
        };
        if ($('r-tela') && navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia && !matchMedia('(pointer: coarse)').matches) {
            $('r-tela').classList.remove('d-none'); $('r-tela').onclick = compartilharTela;
        }
    }
    let respondiGravacao = false;
    const resp = async (aceito) => {
        // Um clique só: trava os botões, avisa o resultado e, se der errado, explica e deixa tentar de novo
        $('r-aceito').disabled = $('r-recuso').disabled = true;
        const caixa = $('r-resposta-gravacao');
        try {
            const r = await post(D.respGravacao, {aceito}); const j = await r.json().catch(() => ({}));
            if (r.ok) {
                respondiGravacao = true; $('r-consentimento').classList.add('d-none');
                caixa.className = 'alert alert-success small py-2'; caixa.textContent = aceito ? 'Sua concordância foi registrada. A gravação começa quando todos os presentes concordarem.' : 'Registrado: você não concorda. A reunião não será gravada.';
            } else if (r.status === 422) {
                respondiGravacao = true; $('r-consentimento').classList.add('d-none');
                caixa.className = 'alert alert-info small py-2'; caixa.textContent = (j.erro || 'Este pedido de gravação já foi respondido.') + ' Não é preciso clicar de novo.';
            } else {
                caixa.className = 'alert alert-danger small py-2';
                caixa.textContent = r.status === 419 ? 'A página ficou muito tempo aberta. Atualize a página (F5) e responda de novo.' : (r.status === 429 ? 'Muitos cliques seguidos. Aguarde um minuto e responda de novo.' : 'Não foi possível registrar agora. Tente de novo.');
            }
        } catch (e) {
            caixa.className = 'alert alert-danger small py-2'; caixa.textContent = 'Sem conexão no momento. Tente de novo.';
        } finally {
            $('r-aceito').disabled = $('r-recuso').disabled = false; logo();
            clearTimeout(caixa._t); caixa._t = setTimeout(() => caixa.classList.add('d-none'), 12000);
        }
    };
    $('r-aceito').onclick = () => resp(true); $('r-recuso').onclick = () => resp(false);
    if (GESTOR) {
        if ($('r-gravar')) $('r-gravar').onclick = async () => {
            if (gravando || estadoGravacao === 'gravando') { $('r-gravar').disabled = true; $('r-gravar').textContent = 'Salvando a gravação…'; await (gravando ? pararGravacao() : post(D.parar)); logo(); return; }
            const r = await post(D.gravar); const j = await r.json(); if (!r.ok) alert(j.erro || 'Não foi possível.'); logo();
        };
        if ($('r-form-votacao')) $('r-form-votacao').onsubmit = async (ev) => {
            ev.preventDefault(); const f = new FormData(ev.target);
            const r = await post(D.votacao, {pergunta: f.get('pergunta'), opcoes: f.get('opcoes'), modo: f.get('modo')});
            const j = await r.json(); if (!r.ok) { alert(j.erro || j.message || 'Não foi possível abrir a votação.'); return; }
            ev.target.reset(); ev.target.closest('details').open = false; logo();
        };
    }
    if (SISTEMA) midia().catch(() => {});
    window.addEventListener('pagehide', () => { const f = new FormData(); f.append('_token', CSRF); navigator.sendBeacon(D.sair, f); });

    ciclo();
})();
</script>
@endsection
