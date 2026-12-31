@extends('layouts.main')

@section('title', 'ASPRA-RN - Atendimento por vídeo')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container-fluid py-3" style="max-width: 1300px" id="vsala"
         data-lado="{{ $lado }}" data-estado="{{ route('video.estado', $s) }}" data-sinal="{{ route('video.sinal', $s) }}" data-sair="{{ route('video.sair', $s) }}"
         @if ($lado === 'atendente') data-gravar="{{ route('video.gravar', $s) }}" data-pedaco="{{ route('video.pedaco', $s) }}" data-parar="{{ route('video.parar', $s) }}" data-anotacoes="{{ route('video.anotacoes', $s) }}" @else data-consentimento="{{ route('video.consentimento', $s) }}" @endif>
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
            <div>
                <h4 class="mb-0"><i class="bi bi-camera-video"></i> Atendimento por vídeo – {{ \App\Models\Video\Sala::AREAS[$s->area] }}</h4>
                <div class="small text-muted">{{ $lado === 'atendente' ? ($s->associado?->nome ?? 'Associado') : 'ASPRA PM/RN' }}{{ $s->assunto ? ' · ' . $s->assunto : '' }}</div>
            </div>
            <div class="d-flex gap-2 align-items-center">
                <span class="badge text-bg-danger d-none" id="v-gravando"><i class="bi bi-record-circle"></i> Gravando</span>
                <span class="badge text-bg-secondary" id="v-tempo"></span>
                <span class="small" id="v-conexao"></span>
            </div>
        </div>

        {{-- Sala de espera --}}
        <div id="v-espera" class="card shadow-sm text-center p-4 mb-3 d-none">
            <div style="font-size:3rem;color:#0a499c"><i class="bi bi-hourglass-split"></i></div>
            <h4 id="v-espera-titulo">Você está na sala de espera</h4>
            <p class="fs-5 mb-1" id="v-na-frente"></p>
            <div class="alert alert-warning py-2 my-2 d-none" id="v-sem-plantonista" role="status"></div>
            <p class="text-muted small">Pode deixar esta página aberta: quando chegar a sua vez, a chamada começa aqui. Se fechar a página, você sai da fila.</p>
        </div>

        {{-- Pedido de gravação (associado decide) --}}
        <div id="v-consentimento" class="alert alert-warning d-none">
            <b>A ASPRA quer gravar este atendimento</b> para que você e a equipe possam rever depois, se surgir alguma dúvida. A gravação fica guardada no sistema da ASPRA e só você e a equipe do setor podem assistir.
            <div class="mt-2 d-flex gap-2"><button class="btn btn-sm btn-success" id="v-aceito">Concordo com a gravação</button><button class="btn btn-sm btn-outline-secondary" id="v-recuso">Não quero que grave</button></div>
        </div>

        <div class="row g-3" id="v-chamada">
            <div class="{{ $lado === 'atendente' ? 'col-lg-8' : 'col-12' }}">
                <button type="button" id="v-ouvir" class="btn btn-warning btn-lg w-100 mb-2 d-none"><i class="bi bi-volume-up-fill"></i> Tocar para ouvir</button>
                <div class="position-relative rounded overflow-hidden" style="background:#0b1d36;aspect-ratio:16/9">
                    <video id="v-remoto" autoplay playsinline class="w-100 h-100" style="object-fit:contain"></video>
                    <div id="v-aviso" class="position-absolute top-50 start-50 translate-middle text-white text-center px-3"><div class="spinner-border mb-2"></div><div id="v-aviso-texto">Preparando…</div></div>
                    <video id="v-local" autoplay playsinline muted class="position-absolute rounded border border-2 border-white" style="width:22%;max-width:220px;right:10px;bottom:10px;background:#000"></video>
                </div>
                <div id="v-ausente" class="alert alert-warning py-2 mt-2 mb-0 d-none" role="status">{{ $lado === 'atendente' ? 'O associado' : 'A equipe' }} não está na chamada agora. Se ninguém voltar em {{ \App\Services\Video\EncerramentoAutomatico::MINUTOS_SOZINHO }} minutos, o atendimento é encerrado.</div>
                <div id="v-sem-camera" class="alert alert-warning small py-2 mt-2 mb-0 d-none" role="status"></div>
                <div id="v-falha-gravacao" class="alert alert-danger small py-2 mt-2 mb-0 d-none" role="alert">Um trecho da gravação não foi salvo. Pare a gravação e peça de novo.</div>
                <div class="d-flex flex-wrap justify-content-center gap-2 mt-2">
                    <button class="btn btn-outline-primary" id="v-mic"><i class="bi bi-mic"></i> Microfone</button>
                    <button class="btn btn-outline-primary" id="v-cam"><i class="bi bi-camera-video"></i> Câmera</button>
                    <button class="btn btn-outline-warning" id="v-fraca" title="Desliga o vídeo e mantém só a voz"><i class="bi bi-reception-1"></i> Internet fraca: só áudio</button>
                    <button class="btn btn-outline-primary d-none" id="v-tela" title="Mostra para a outra pessoa a tela do seu computador, uma janela ou uma aba"><i class="bi bi-display"></i> Compartilhar tela</button>
                    @if ($lado === 'atendente')
                        <button class="btn btn-outline-danger" id="v-gravar"><i class="bi bi-record-circle"></i> Pedir para gravar</button>
                    @endif
                    <form method="POST" action="{{ route('video.sair', $s) }}" onsubmit="return confirm('Encerrar o atendimento por vídeo?')">@csrf<button class="btn btn-danger"><i class="bi bi-telephone-x"></i> {{ $lado === 'atendente' ? 'Encerrar atendimento' : 'Sair' }}</button></form>
                </div>
            </div>
            @if ($lado === 'atendente')
                <div class="col-lg-4">
                    <div class="card shadow-sm mb-2"><div class="card-body small">
                        <b>{{ $s->associado?->nome ?? 'Associado' }}</b>
                        @if ($s->associado)<div>{{ $s->associado->graduacao ?? '' }} · CPF {{ $s->associado->cpf }}</div><a href="{{ route('associado.show', $s->associado_id) }}" target="_blank">Abrir a ficha</a>@endif
                    </div></div>
                    <div class="card shadow-sm"><div class="card-body">
                        <label class="form-label small fw-semibold">Anotações do atendimento (internas)</label>
                        <textarea id="v-notas" class="form-control form-control-sm" rows="10" maxlength="5000">{{ $s->anotacoes }}</textarea>
                        <div class="small text-muted" id="v-notas-ok"></div>
                    </div></div>
                </div>
            @endif
        </div>
        <div id="v-fim" class="alert alert-secondary d-none mt-3">Este atendimento foi encerrado. <a href="{{ $lado === 'atendente' ? route('video.painel') : route('minha-area.video') }}">Voltar</a></div>
    </div>

<script>
(function () {
    const raiz = document.getElementById('vsala'), D = raiz.dataset, LADO = D.lado, ATD = LADO === 'atendente';
    const CSRF = '{{ csrf_token() }}', ICE = @json($ice);
    const $ = (id) => document.getElementById(id);
    let pc = null, local = null, ultimo = 0, primeira = true, fila = [], remotoDefinido = false, conectado = false, status = '{{ $s->status }}';
    let fraca = false, gravador = null, gravando = false, ctxGravacao = null, remotoGravado = null, timer = null;

    const post = (url, dados, json = true) => fetch(url, {method: 'POST', credentials: 'same-origin', headers: json ? {'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, Accept: 'application/json'} : {'X-CSRF-TOKEN': CSRF, Accept: 'application/json'}, body: json ? JSON.stringify(dados || {}) : dados});
    const sinal = (tipo, dados) => post(D.sinal, {tipo, dados: dados === undefined ? null : JSON.stringify(dados)});
    const ESTADOS = {new: ['ligando…', 'text-muted'], connecting: ['ligando…', 'text-muted'], connected: ['conectado', 'text-success'], disconnected: ['a ligação caiu', 'text-warning'], failed: ['não foi possível ligar', 'text-danger'], closed: ['encerrada', 'text-muted']};
    let demora = null, telaTrack = null, telaSemCamera = false;
    const aviso = (t) => { $('v-aviso').classList.toggle('d-none', !t); if (t) $('v-aviso-texto').textContent = t; };

    function avisarSemCamera(erro) {
        const motivo = erro.name === 'NotAllowedError' ? 'A câmera não foi liberada no navegador' : (erro.name === 'NotReadableError' ? 'A câmera está sendo usada por outro programa' : 'Câmera não encontrada neste aparelho');
        $('v-sem-camera').textContent = motivo + ': a outra pessoa só vai ouvir você. Se corrigir, recarregue a página.'; $('v-sem-camera').classList.remove('d-none');
    }

    async function midia() {
        if (local) return local;
        const video = fraca ? false : {width: {ideal: 640, max: 640}, height: {ideal: 360, max: 360}, frameRate: {ideal: 15, max: 15}};
        try { local = await navigator.mediaDevices.getUserMedia({audio: {echoCancellation: true, noiseSuppression: true, autoGainControl: true}, video}); }
        catch (e) {
            try { local = await navigator.mediaDevices.getUserMedia({audio: true, video: false}); $('v-cam').disabled = true; avisarSemCamera(e); }
            catch (e2) { aviso('Não foi possível usar o microfone. Libere a permissão do navegador e recarregue a página.'); throw e2; }
        }
        $('v-local').srcObject = local;
        return local;
    }

    async function limitarBanda() {
        if (!pc) return;
        for (const s of pc.getSenders()) {
            if (!s.track || s.track.kind !== 'video') continue;
            const p = s.getParameters(); if (!p.encodings || !p.encodings.length) p.encodings = [{}];
            p.encodings[0].maxBitrate = fraca ? 60000 : (telaTrack ? 700000 : 350000); p.encodings[0].maxFramerate = fraca ? 5 : (telaTrack ? 8 : 15);
            try { await s.setParameters(p); } catch (e) {}
        }
    }

    // O navegador pode segurar o som até a pessoa tocar na tela: nesse caso aparece o botão "Tocar para ouvir"
    function ouvir() {
        $('v-remoto').play().then(() => $('v-ouvir').classList.add('d-none')).catch((e) => { if (e.name === 'NotAllowedError') $('v-ouvir').classList.remove('d-none'); });
    }
    $('v-ouvir').onclick = ouvir;

    function novaConexao() {
        if (pc) { pc.close(); }
        pc = new RTCPeerConnection({iceServers: ICE}); remotoDefinido = false; fila = []; conectado = false;
        pc.onicecandidate = (e) => { if (e.candidate) sinal('ice', e.candidate); };
        pc.ontrack = (e) => { $('v-remoto').srcObject = e.streams[0]; ouvir(); };
        // Estado da ligação em português, na barra e no meio da tela (antes a tela ficava escura sem explicação)
        const meu = pc; clearTimeout(demora);
        demora = setTimeout(() => { if (pc === meu && !conectado) aviso('A ligação está demorando. Se a imagem não aparecer, recarregue a página.'); }, 15000);
        pc.onconnectionstatechange = () => {
            if (pc !== meu) return;
            const st = pc.connectionState;
            conectado = st === 'connected';
            $('v-conexao').innerHTML = '<span class="' + (ESTADOS[st] || ESTADOS.new)[1] + '">' + (conectado ? '<i class="bi bi-wifi"></i> ' : '') + (ESTADOS[st] || ESTADOS.new)[0] + '</span>';
            if (conectado) { clearTimeout(demora); aviso(null); limitarBanda(); agendar(4000); if (gravando && $('v-remoto').srcObject !== remotoGravado) trocarGravacao(); }
            if (st === 'disconnected') aviso('A ligação caiu. Tentando religar…');
            if (st === 'failed') aviso('Não foi possível ligar o vídeo. Tentando de novo… Se não aparecer, recarregue a página.');
            if (st === 'failed' && !ATD) sinal('pronto'); // pede nova tentativa
        };
        local.getTracks().forEach((t) => pc.addTrack(t, local));
        if (telaTrack && !telaSemCamera) { const x = videoSender(); if (x) x.replaceTrack(telaTrack); }
    }

    async function ofertar() {
        await midia(); novaConexao(); aviso('Conectando ao associado…');
        // Sem câmera própria, ainda pede o vídeo do outro lado: a resposta não pode incluir vídeo se a oferta só tiver áudio
        if (!local.getVideoTracks().length) pc.addTransceiver('video', {direction: 'recvonly'});
        const oferta = await pc.createOffer(); await pc.setLocalDescription(oferta); sinal('oferta', pc.localDescription);
    }

    async function adicionarIce(c) { if (remotoDefinido) { try { await pc.addIceCandidate(c); } catch (e) {} } else fila.push(c); }
    async function aplicarFila() { remotoDefinido = true; for (const c of fila) { try { await pc.addIceCandidate(c); } catch (e) {} } fila = []; }

    async function tratar(sinais) {
        if (primeira) { // ao abrir a página, só interessa a partir do último "pronto" (atendente) ou da última "oferta" (associado)
            const chave = ATD ? 'pronto' : 'oferta';
            let i = -1; sinais.forEach((s, k) => { if (s.tipo === chave) i = k; });
            sinais = i >= 0 ? sinais.slice(i) : sinais.filter((s) => s.tipo === 'gravar' || s.tipo === 'sair');
            primeira = false;
        }
        for (const s of sinais) { try { await tratarUm(s); } catch (e) { console.warn('sinal', s.tipo, e); } } // um erro não perde os sinais seguintes
    }

    async function tratarUm(s) {
        {
            const dados = s.dados ? JSON.parse(s.dados) : null;
            if (ATD && s.tipo === 'pronto') {
                await ofertar();
            } else if (!ATD && s.tipo === 'oferta') {
                await midia(); novaConexao(); aviso('Conectando…');
                await pc.setRemoteDescription(dados); await aplicarFila();
                const resp = await pc.createAnswer(); await pc.setLocalDescription(resp); sinal('resposta', pc.localDescription);
            } else if (ATD && s.tipo === 'resposta' && pc) {
                await pc.setRemoteDescription(dados); await aplicarFila();
            } else if (s.tipo === 'ice' && pc) {
                await adicionarIce(dados);
            }
        }
    }

    function mostrarEstado(e) {
        status = e.status;
        const espera = !ATD && e.status === 'espera';
        $('v-espera').classList.toggle('d-none', !espera);
        $('v-chamada').classList.toggle('d-none', espera || !['em_andamento', 'chamando'].includes(e.status));
        $('v-sem-plantonista').classList.toggle('d-none', !e.aviso_plantao); $('v-sem-plantonista').textContent = e.aviso_plantao || '';
        if (espera) $('v-na-frente').innerHTML = e.na_frente === 0 && e.aviso_plantao ? 'Você é o(a) primeiro(a) da fila.' : e.na_frente === 0 ? '<b>Você é o(a) próximo(a)!</b> Aguarde, já vamos atender.' : 'Há <b>' + e.na_frente + '</b> pessoa' + (e.na_frente > 1 ? 's' : '') + ' na sua frente no setor ' + e.setor + '.';
        if (ATD && e.status === 'chamando') aviso('Chamando o associado… Deixe esta página aberta: a chamada toca para ele enquanto você estiver aqui.');
        $('v-ausente').classList.toggle('d-none', !e.outro_ausente || conectado);
        $('v-tempo').textContent = e.duracao ? e.duracao : '';
        const grav = ['aceita', 'gravando'].includes(e.gravacao);
        $('v-gravando').classList.toggle('d-none', !grav);
        if (!ATD) $('v-consentimento').classList.toggle('d-none', e.gravacao !== 'pedida');
        if (ATD) {
            const b = $('v-gravar');
            if (parando) { b.disabled = true; b.innerHTML = 'Salvando a gravação…'; }
            else if (e.gravacao === 'pedida') { b.disabled = true; b.innerHTML = 'Aguardando o associado autorizar…'; }
            else if (e.gravacao === 'recusada') { b.disabled = true; b.innerHTML = 'O associado não autorizou a gravação'; }
            else if (grav) { b.disabled = false; b.innerHTML = '<i class="bi bi-stop-circle"></i> Parar gravação'; }
            else if (e.gravacao === 'gravada') { b.disabled = false; b.innerHTML = '<i class="bi bi-record-circle"></i> Gravar de novo (novo pedido)'; }
            else { b.disabled = false; b.innerHTML = '<i class="bi bi-record-circle"></i> Pedir para gravar'; }
            if (grav && !gravando && !parando) iniciarGravacao();
        }
        if (['encerrada', 'cancelada'].includes(e.status)) encerrar();
    }

    async function ciclo() {
        try {
            const r = await fetch(D.estado + '?depois=' + ultimo, {credentials: 'same-origin', headers: {Accept: 'application/json'}});
            if (r.ok) {
                const e = await r.json();
                const antes = status;
                mostrarEstado(e);
                if (e.sinais.length) { ultimo = e.sinais[e.sinais.length - 1].id; await tratar(e.sinais); }
                if (!ATD && e.status === 'em_andamento' && (antes !== 'em_andamento' || !local)) { await midia(); aviso('Aguardando a equipe…'); sinal('pronto'); }
                if (ATD && e.status === 'em_andamento' && !local) { await midia(); aviso('Aguardando o associado ligar a câmera…'); }
            }
        } catch (err) {}
        if (!['encerrada', 'cancelada'].includes(status)) agendar(conectado ? 4000 : (status === 'espera' ? 3000 : 1500));
    }
    function agendar(ms) { clearTimeout(timer); timer = setTimeout(ciclo, ms); }

    // ------------------------------------------------ compartilhar a tela (só no computador; celular não permite pelo navegador)
    function videoSender() { return pc && pc.getSenders().find((x) => x.track && x.track.kind === 'video'); }
    function religar() { if (ATD) ofertar(); else sinal('pronto'); }
    function botaoTela() {
        const b = $('v-tela');
        b.classList.toggle('btn-primary', !!telaTrack); b.classList.toggle('btn-outline-primary', !telaTrack);
        b.innerHTML = telaTrack ? '<i class="bi bi-display"></i> Parar de compartilhar' : '<i class="bi bi-display"></i> Compartilhar tela';
    }
    async function compartilharTela() {
        if (telaTrack) return pararTela();
        if (!local) return;
        let tela;
        try { tela = await navigator.mediaDevices.getDisplayMedia({video: {frameRate: {ideal: 8, max: 10}, width: {max: 1920}, height: {max: 1080}}, audio: false}); }
        catch (e) { return; }
        if (['encerrada', 'cancelada'].includes(status)) { tela.getTracks().forEach((t) => t.stop()); return; } // acabou enquanto a pessoa escolhia
        telaTrack = tela.getVideoTracks()[0]; try { telaTrack.contentHint = 'detail'; } catch (e) {}
        telaTrack.onended = () => pararTela();
        telaSemCamera = !local.getVideoTracks().length;
        if (telaSemCamera) { local.addTrack(telaTrack); religar(); }
        else { const x = videoSender(); if (x) x.replaceTrack(telaTrack); }
        $('v-local').srcObject = new MediaStream([telaTrack]); botaoTela(); limitarBanda();
    }
    function pararTela() {
        if (!telaTrack) return;
        const tt = telaTrack; telaTrack = null; tt.onended = null; tt.stop();
        if (telaSemCamera) { local.removeTrack(tt); religar(); }
        else { const x = videoSender(); if (x) x.replaceTrack(local.getVideoTracks()[0] || null); }
        telaSemCamera = false; $('v-local').srcObject = local; botaoTela(); limitarBanda();
    }
    if (navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia && !matchMedia('(pointer: coarse)').matches) {
        $('v-tela').classList.remove('d-none'); $('v-tela').onclick = compartilharTela;
    }

    function encerrar() {
        clearTimeout(timer); pararGravacao(); if (telaTrack) { telaTrack.onended = null; telaTrack.stop(); telaTrack = null; }
        if (pc) pc.close(); if (local) local.getTracks().forEach((t) => t.stop());
        $('v-chamada').classList.add('d-none'); $('v-espera').classList.add('d-none'); $('v-fim').classList.remove('d-none');
    }

    // ------------------------------------------------ botões
    $('v-mic').onclick = () => { if (!local) return; const t = local.getAudioTracks()[0]; if (t) { t.enabled = !t.enabled; $('v-mic').classList.toggle('btn-danger', !t.enabled); $('v-mic').innerHTML = t.enabled ? '<i class="bi bi-mic"></i> Microfone' : '<i class="bi bi-mic-mute"></i> Mudo'; } };
    $('v-cam').onclick = () => { if (!local) return; const t = local.getVideoTracks()[0]; if (t) { t.enabled = !t.enabled; $('v-cam').classList.toggle('btn-danger', !t.enabled); } };
    $('v-fraca').onclick = () => {
        fraca = !fraca; if (fraca) pararTela(); $('v-tela').disabled = fraca; // só áudio: a tela também para
        const t = local && local.getVideoTracks()[0]; if (t) t.enabled = !fraca;
        $('v-fraca').classList.toggle('btn-warning', fraca); $('v-fraca').innerHTML = fraca ? '<i class="bi bi-reception-4"></i> Voltar o vídeo' : '<i class="bi bi-reception-1"></i> Internet fraca: só áudio';
        limitarBanda();
    };
    if (!ATD) {
        const responder = async (aceito) => { await post(D.consentimento, {aceito}); $('v-consentimento').classList.add('d-none'); };
        $('v-aceito').onclick = () => responder(true); $('v-recuso').onclick = () => responder(false);
    } else {
        $('v-gravar').onclick = async () => { $('v-gravar').disabled = true; if (gravando) { $('v-gravar').textContent = 'Salvando a gravação…'; await pararGravacao(); } else await post(D.gravar); agendar(500); };
        let espera; $('v-notas').oninput = () => { clearTimeout(espera); espera = setTimeout(async () => { await post(D.anotacoes, {anotacoes: $('v-notas').value}); $('v-notas-ok').textContent = 'salvo'; }, 1200); };
    }

    // ------------------------------------------------ gravação (no navegador de quem atende, só depois do "concordo")
    function iniciarGravacao() {
        const remoto = $('v-remoto').srcObject; if (!remoto || !local || !window.MediaRecorder) return;
        envios = envios.then(() => { inicioSalvo = false; }); remotoGravado = remoto; $('v-falha-gravacao').classList.add('d-none');
        const ctx = ctxGravacao = new AudioContext(), destino = ctx.createMediaStreamDestination();
        [remoto, local].forEach((s) => { if (s.getAudioTracks().length) ctx.createMediaStreamSource(s).connect(destino); });
        const faixas = [...remoto.getVideoTracks().slice(0, 1), ...destino.stream.getAudioTracks()];
        const tipo = ['video/webm;codecs=vp8,opus', 'video/webm', 'audio/webm'].find((t) => MediaRecorder.isTypeSupported(t));
        gravador = new MediaRecorder(new MediaStream(faixas), {mimeType: tipo, videoBitsPerSecond: 300000, audioBitsPerSecond: 32000});
        gravador.ondataavailable = (e) => { if (e.data && e.data.size) enviarTrecho(e.data); };
        gravador.start(10000); gravando = true;
    }

    // Os trechos vão um de cada vez, na ordem; o primeiro de cada gravação avisa o servidor de que é outra
    let envios = Promise.resolve(), inicioSalvo = false, parando = null;
    function enviarTrecho(blob) {
        const falhou = () => $('v-falha-gravacao').classList.remove('d-none');
        envios = envios.then(async () => {
            const f = new FormData(); f.append('pedaco', blob, 'pedaco.webm'); if (!inicioSalvo) f.append('inicio', '1');
            const r = await post(D.pedaco, f, false); if (r.ok) inicioSalvo = true; else falhou();
        }).catch(falhou);
    }
    // A ligação foi refeita (caiu, ou alguém sem câmera compartilhou a tela): o som e a imagem agora são outros.
    // Fecha esta parte e continua em outra, com a mesma autorização; senão a voz da outra pessoa deixaria de ser gravada.
    let trocando = Promise.resolve();
    function trocarGravacao() {
        const antigo = gravador, ctx = ctxGravacao; remotoGravado = $('v-remoto').srcObject;
        trocando = (antigo.state === 'inactive' ? Promise.resolve() : new Promise((ok) => { antigo.onstop = ok; antigo.stop(); })).then(() => {
            if (!gravando) return; // mandaram parar enquanto trocava
            ctx.close().catch(() => {}); gravando = false; iniciarGravacao();
        });
    }
    /** Só termina depois que o trecho final chegou ao servidor */
    function pararGravacao() {
        if (parando) return parando;
        if (!gravando) return Promise.resolve();
        gravando = false;
        const fim = trocando.then(() => gravador.state === 'inactive' ? null : new Promise((ok) => { gravador.onstop = ok; gravador.stop(); }));
        fim.then(() => ctxGravacao.close()).catch(() => {});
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

    ciclo();
})();
</script>
@endsection
