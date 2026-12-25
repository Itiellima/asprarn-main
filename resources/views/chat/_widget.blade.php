{{--
    Chat do site (visitante ou associado logado). A equipe responde em Atendimento (o mesmo do WhatsApp).
    Não aparece para a equipe, que atende pela tela de Atendimento.
--}}
@php
    $chatUser = auth()->user();
    $chatMostra = \Illuminate\Support\Facades\Schema::hasColumn('wpp_canais', 'tipo')
        && \App\Models\Whatsapp\Canal::where('tipo', 'site')->where('ativo', true)->exists()
        && (!$chatUser || $chatUser->getRoleNames()->diff(['associado', 'user'])->isEmpty())
        && !request()->routeIs('video.*'); // na chamada de vídeo o botão atrapalha
@endphp
@if ($chatMostra)
<div id="aspra-chat" data-logado="{{ $chatUser ? 1 : 0 }}" data-nome="{{ $chatUser?->name }}">
    <button type="button" id="aspra-chat-botao" aria-label="Abrir o chat com a ASPRA"><i class="bi bi-chat-dots-fill"></i> <span>Fale com a ASPRA</span></button>
    <div id="aspra-chat-janela" hidden role="dialog" aria-label="Chat com a ASPRA">
        <div class="ac-topo">
            <div><b>Chat da ASPRA PM/RN</b><div class="ac-situacao" id="ac-situacao">Começa com um atendimento automático</div></div>
            <button type="button" class="btn-close btn-close-white" id="ac-fechar" aria-label="Fechar"></button>
        </div>
        <form id="ac-inicio" class="ac-corpo">
            <p class="small mb-2">Olá! Escreva sua dúvida. Primeiro um <b>sistema automático</b> pergunta o assunto; depois uma pessoa da equipe do setor continua a conversa, com o nome dela.</p>
            @guest
                <input name="nome" class="form-control form-control-sm mb-2" placeholder="Seu nome completo" maxlength="120" required autocomplete="name">
                <input name="chamar_de" class="form-control form-control-sm mb-2" placeholder="Como prefere ser chamado(a)?" maxlength="60" required>
                <input name="cpf" class="form-control form-control-sm mb-2" placeholder="Seu CPF" maxlength="14" required inputmode="numeric" id="ac-cpf">
                <input name="email" type="email" class="form-control form-control-sm mb-2" placeholder="E-mail (opcional)" maxlength="190">
                <input name="telefone" class="form-control form-control-sm mb-2" placeholder="Celular com DDD (opcional)" maxlength="30">
            @endguest
            <input name="website" tabindex="-1" autocomplete="off" style="position:absolute;left:-5000px" aria-hidden="true">
            <textarea name="mensagem" class="form-control form-control-sm mb-2" rows="3" placeholder="Sua mensagem" maxlength="2000" required></textarea>
            @guest
                <div class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="aceite" value="1" id="ac-aceite" required>
                    <label class="form-check-label" for="ac-aceite">Li e concordo: meu nome e CPF servem para a ASPRA me identificar; meus dados são usados só para este atendimento, e a conversa fica registrada na ASPRA.</label></div>
            @endguest
            <div class="text-danger small mb-2" id="ac-erro"></div>
            <button class="btn btn-sm w-100 ac-azul">Começar conversa</button>
        </form>
        <div id="ac-conversa" hidden>
            <div class="ac-mensagens" id="ac-mensagens" aria-live="polite"></div>
            <div class="ac-opcoes" id="ac-opcoes"></div>
            <form id="ac-form" class="ac-rodape">
                <input name="texto" class="form-control form-control-sm" placeholder="Escreva aqui…" maxlength="2000" autocomplete="off" required>
                <button class="btn btn-sm ac-azul" aria-label="Enviar"><i class="bi bi-send"></i></button>
            </form>
            <div class="ac-novo" id="ac-novo" hidden><button type="button" class="btn btn-sm btn-outline-primary w-100" id="ac-recomecar">Começar outra conversa</button></div>
        </div>
    </div>
</div>
<style>
    #aspra-chat-botao{position:fixed;left:18px;bottom:18px;z-index:1050;background:#0a499c;color:#fff;border:0;border-radius:30px;padding:10px 16px;box-shadow:0 4px 14px rgba(0,0,0,.25);font-weight:600}
    #aspra-chat-janela{position:fixed;left:18px;bottom:76px;z-index:1051;width:340px;max-width:calc(100vw - 36px);height:480px;max-height:calc(100vh - 100px);background:var(--bs-body-bg);border-radius:12px;box-shadow:0 8px 30px rgba(0,0,0,.3);display:flex;flex-direction:column;overflow:hidden}
    #aspra-chat-janela[hidden]{display:none}
    .ac-topo{background:#0a499c;color:#fff;padding:10px 12px;display:flex;justify-content:space-between;align-items:flex-start}
    .ac-situacao{font-size:.78rem;opacity:.9}
    .ac-corpo{padding:12px;overflow:auto}
    #ac-conversa{display:flex;flex-direction:column;flex:1;min-height:0}
    #ac-conversa[hidden]{display:none}
    .ac-mensagens{flex:1;overflow:auto;padding:10px;background:rgba(10,73,156,.05)}
    .ac-msg{max-width:85%;margin-bottom:8px;padding:6px 10px;border-radius:10px;font-size:.88rem;white-space:pre-wrap;word-wrap:break-word}
    .ac-msg .ac-autor{font-size:.72rem;font-weight:700;display:block}
    .ac-msg .ac-hora{font-size:.68rem;opacity:.7;display:block;text-align:right}
    .ac-voce{margin-left:auto;background:#0a499c;color:#fff}
    .ac-equipe{background:var(--bs-body-bg);border:1px solid rgba(10,73,156,.3)}
    .ac-robo{background:var(--bs-secondary-bg);border:1px dashed var(--bs-border-color)}
    .ac-opcoes{display:flex;flex-wrap:wrap;gap:4px;padding:6px 10px}
    .ac-opcoes button{font-size:.78rem}
    .ac-rodape{display:flex;gap:6px;padding:8px;border-top:1px solid var(--bs-border-color)}
    .ac-novo{padding:8px}
    .ac-azul{background:#0a499c;color:#fff}
    /* No celular, o botão vira só o ícone para não cobrir o conteúdo */
    @media (max-width: 576px){#aspra-chat-botao{padding:0;width:54px;height:54px;border-radius:50%;font-size:1.4rem;left:14px;bottom:14px}#aspra-chat-botao span{display:none}#aspra-chat-janela{left:8px;bottom:76px;max-width:calc(100vw - 16px)}}.ac-azul:hover{background:#083b7d;color:#fff}
</style>
<script>
(function () {
    const raiz = document.getElementById('aspra-chat');
    if (!raiz) return;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
    const $ = (id) => document.getElementById(id);
    const CHAVE = 'aspraChatToken';
    let token = null, ultimo = 0, timer = null;
    try { token = localStorage.getItem(CHAVE); } catch (e) {}

    const esc = (t) => (t || '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const negrito = (t) => esc(t).replace(/\*([^*\n]+)\*/g, '<b>$1</b>');

    async function chamar(url, metodo, dados) {
        const r = await fetch(url, {method: metodo, headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf}, body: dados ? JSON.stringify(dados) : undefined, credentials: 'same-origin'});
        const j = await r.json().catch(() => ({}));
        if (r.status === 429) throw new Error('Muitas tentativas seguidas. Aguarde alguns minutos e tente de novo, ou use o WhatsApp da ASPRA.');
        if (r.status === 419) throw new Error('A página ficou aberta muito tempo. Atualize a página e tente de novo.');
        if (!r.ok && r.status !== 409) throw new Error(j.erro || (j.errors ? Object.values(j.errors)[0][0] : 'Não foi possível falar com o servidor. Tente de novo.'));
        return j;
    }

    function mostrar(e) {
        $('ac-situacao').textContent = e.situacao || '';
        (e.mensagens || []).forEach((m) => {
            if (m.id <= ultimo) return;
            ultimo = m.id;
            const d = document.createElement('div');
            d.className = 'ac-msg ac-' + m.de;
            d.innerHTML = (m.de !== 'voce' ? '<span class="ac-autor">' + esc(m.autor) + '</span>' : '') + negrito(m.texto) + '<span class="ac-hora">' + esc(m.hora) + '</span>';
            $('ac-mensagens').appendChild(d);
            $('ac-mensagens').scrollTop = 1e9;
        });
        $('ac-opcoes').innerHTML = '';
        (e.opcoes || []).forEach((o) => {
            const b = document.createElement('button');
            b.type = 'button'; b.className = 'btn btn-outline-primary btn-sm'; b.textContent = o.opcao + ' – ' + o.nome;
            b.onclick = () => enviar(o.opcao);
            $('ac-opcoes').appendChild(b);
        });
        const fechada = e.status === 'encerrada';
        $('ac-form').hidden = fechada; $('ac-novo').hidden = !fechada;
        if (fechada) { clearInterval(timer); try { localStorage.removeItem(CHAVE); } catch (x) {} }
    }

    function abrirConversa() { $('ac-inicio').hidden = true; $('ac-conversa').hidden = false; }
    async function atualizar() { if (!token) return; try { mostrar(await chamar('/chat/' + token + '?depois=' + ultimo, 'GET')); } catch (e) {} }
    function vigiar() { clearInterval(timer); timer = setInterval(atualizar, 5000); }

    async function enviar(texto) {
        try { mostrar(await chamar('/chat/' + token, 'POST', {texto, depois: ultimo})); } catch (e) { alert(e.message); }
    }

    $('aspra-chat-botao').onclick = () => {
        const j = $('aspra-chat-janela'); j.hidden = !j.hidden;
        if (!j.hidden && token) { abrirConversa(); atualizar(); vigiar(); }
    };
    $('ac-fechar').onclick = () => { $('aspra-chat-janela').hidden = true; clearInterval(timer); };
    $('ac-inicio').onsubmit = async (ev) => {
        ev.preventDefault(); $('ac-erro').textContent = '';
        const dados = Object.fromEntries(new FormData(ev.target).entries());
        try {
            const e = await chamar('/chat/iniciar', 'POST', dados);
            token = e.token; try { localStorage.setItem(CHAVE, token); } catch (x) {}
            abrirConversa(); mostrar(e); vigiar();
        } catch (e) { $('ac-erro').textContent = e.message; }
    };
    const cpf = $('ac-cpf');
    if (cpf) cpf.oninput = () => { let d = cpf.value.replace(/\D/g, '').slice(0, 11); cpf.value = d.replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d{1,2})$/, '$1-$2'); };
    $('ac-form').onsubmit = (ev) => { ev.preventDefault(); const i = ev.target.texto; const t = i.value.trim(); if (t) { i.value = ''; enviar(t); } };
    $('ac-recomecar').onclick = () => { token = null; ultimo = 0; $('ac-mensagens').innerHTML = ''; $('ac-conversa').hidden = true; $('ac-inicio').hidden = false; $('ac-inicio').reset(); };
})();
</script>
@endif
