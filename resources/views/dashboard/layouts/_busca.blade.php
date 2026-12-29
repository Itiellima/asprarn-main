{{-- Busca do painel: os registros vêm do BuscaService; as telas saem dos próprios botões do menu, que já respeitam o perfil --}}
<div class="position-relative mx-auto mb-3" style="max-width: 720px" id="busca-painel" data-url="{{ route('busca') }}" data-token="{{ csrf_token() }}">
    <div class="input-group">
        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
        <input type="search" class="form-control" id="busca-texto" maxlength="150" autocomplete="off" aria-label="O que você quer fazer?" aria-controls="busca-resultado"
            placeholder="O que você quer fazer? Ex.: associado João, ofício Comando, reunião">
    </div>
    <div id="busca-resultado" class="list-group shadow position-absolute w-100 d-none text-start" style="z-index: 1050; max-height: 65vh; overflow-y: auto" role="region" aria-live="polite"></div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const caixa = document.getElementById('busca-painel'), campo = document.getElementById('busca-texto'), lista = document.getElementById('busca-resultado');
        if (!caixa) return;
        const simples = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        const vazias = ['para', 'com', 'por', 'pelo', 'pela', 'que', 'sobre', 'dos', 'das', 'uma', 'quero', 'queria', 'preciso', 'ver', 'abrir', 'iniciar', 'marcar', 'fazer', 'criar', 'buscar', 'procurar', 'tal'];
        const telas = Array.from(document.querySelectorAll('#menu-painel a[href]')).map((a) => {
            const c = a.cloneNode(true); c.querySelectorAll('.badge').forEach((b) => b.remove());
            const nome = c.textContent.trim().replace(/\s+/g, ' ');
            return { nome, href: a.href, palavras: simples(nome).split(/[^a-z0-9]+/) };
        });
        // "iniciar reunião" acha "Reuniões por vídeo": compara o começo das palavras
        const acharTelas = (texto) => {
            const ps = simples(texto).split(/[^a-z0-9]+/).filter((p) => p.length >= 3 && !vazias.includes(p)).map((p) => p.slice(0, 5));
            return telas.map((t) => ({ ...t, n: ps.filter((p) => t.palavras.some((w) => w.startsWith(p))).length }))
                .filter((t) => t.n > 0).sort((a, b) => b.n - a.n).slice(0, 5);
        };
        const titulo = (t) => { const d = document.createElement('div'); d.className = 'list-group-item bg-light small fw-semibold py-1'; d.textContent = t; lista.appendChild(d); };
        const aviso = (t) => { const d = document.createElement('div'); d.className = 'list-group-item small text-muted'; d.textContent = t; lista.appendChild(d); };
        const item = (nome, detalhe, href) => {
            const a = document.createElement('a'); a.className = 'list-group-item list-group-item-action py-2'; a.href = href; a.textContent = nome;
            if (detalhe) { const s = document.createElement('div'); s.className = 'small text-muted'; s.textContent = detalhe; a.appendChild(s); }
            lista.appendChild(a);
        };
        const desenhar = (texto, grupos, recado) => {
            lista.replaceChildren();
            const ts = acharTelas(texto);
            if (ts.length) { titulo('Telas'); ts.forEach((t) => item(t.nome, '', t.href)); }
            (grupos || []).forEach((g) => { titulo(g.grupo); g.itens.forEach((i) => item(i.titulo, i.detalhe, i.link)); });
            if (recado) aviso(recado);
            else if (!ts.length && !(grupos || []).length) aviso('Nada encontrado. Tente com menos palavras, um nome ou um número.');
            lista.classList.remove('d-none');
        };
        let espera, pedido;
        const buscar = async () => {
            const texto = campo.value.trim();
            if (pedido) pedido.abort();
            if (texto.length < 3) { lista.classList.add('d-none'); return; }
            desenhar(texto, [], 'Procurando…');
            const este = pedido = new AbortController();
            try {
                const r = await fetch(caixa.dataset.url, { method: 'POST', signal: este.signal, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': caixa.dataset.token }, body: JSON.stringify({ texto }) });
                if (!r.ok) throw new Error(String(r.status));
                const grupos = (await r.json()).grupos;
                if (!este.signal.aborted) desenhar(texto, grupos);
            } catch (e) {
                if (este.signal.aborted) return;
                desenhar(texto, [], e.message === '429' ? 'Muitas buscas seguidas. Espere um minuto.' : ['401', '419'].includes(e.message) ? 'Sua sessão venceu. Recarregue a página.' : 'Não foi possível buscar agora. Tente de novo.');
            }
        };
        campo.addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(buscar, 350); });
        campo.addEventListener('focus', () => { if (lista.childElementCount && campo.value.trim().length >= 3) lista.classList.remove('d-none'); });
        caixa.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') { lista.classList.add('d-none'); campo.focus(); lista.classList.add('d-none'); }
            if (e.key === 'Enter' && e.target === campo) { e.preventDefault(); clearTimeout(espera); buscar(); }
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                const links = Array.from(lista.querySelectorAll('a')); if (!links.length || lista.classList.contains('d-none')) return;
                e.preventDefault(); const i = links.indexOf(document.activeElement) + (e.key === 'ArrowDown' ? 1 : -1);
                i < 0 ? campo.focus() : links[Math.min(i, links.length - 1)].focus();
            }
        });
        document.addEventListener('click', (e) => { if (!caixa.contains(e.target)) lista.classList.add('d-none'); });
    });
</script>
