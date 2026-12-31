@extends('layouts.main')

@section('title', 'ASPRA-RN - Recados da equipe')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <style>
        .rc-lista { max-height: 70vh; overflow-y: auto; }
        .rc-conv { cursor: pointer; } .rc-conv.active { background: #e8eef8; border-left: 4px solid #0a499c; }
        #rc-recados { height: 58vh; overflow-y: auto; background: #f4f6fa; padding: 12px; border-radius: 8px; }
        .rc-msg { max-width: 78%; padding: 7px 11px; border-radius: 12px; margin-bottom: 6px; background: #fff; box-shadow: 0 1px 1px rgba(0,0,0,.08); white-space: pre-wrap; word-wrap: break-word; }
        .rc-msg.meu { margin-left: auto; background: #dce8fb; }
        .rc-msg.imp { border: 2px solid #dc3545; }
        .rc-msg .rc-autor { font-size: .75rem; font-weight: 600; color: #0a499c; }
        .rc-msg .rc-hora { font-size: .7rem; color: #6c757d; text-align: right; }
        .rc-aviso { text-align: center; font-size: .78rem; color: #6c757d; margin: 6px 0; }
        @media (max-width: 767px) { .rc-lista { max-height: none; } #rc-recados { height: 55vh; } }
    </style>
    <div class="container py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
            <div>
                <h3 class="mb-0"><i class="bi bi-chat-dots"></i> Recados da equipe</h3>
                <div class="small text-muted">Conversa rápida da equipe dentro do sistema, no lugar dos grupos de celular. Só quem participa da conversa lê os recados.</div>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-sm btn-primary" data-bs-toggle="collapse" data-bs-target="#rc-nova"><i class="bi bi-person-plus"></i> Nova conversa</button>
                @if ($presidencia)<button class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#rc-novo-grupo"><i class="bi bi-people"></i> Novo grupo</button>@endif
            </div>
        </div>

        <div class="collapse mb-3" id="rc-nova">
            <form method="POST" action="{{ route('recados.direta') }}" class="card card-body">@csrf
                <label class="form-label small fw-semibold">Conversar com</label>
                <div class="input-group input-group-sm">
                    <select name="user_id" class="form-select" required><option value="">Escolha a pessoa da equipe…</option>
                        @foreach ($equipe as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
                    <button class="btn btn-primary">Abrir conversa</button>
                </div>
            </form>
        </div>
        @if ($presidencia)
            <div class="collapse mb-3" id="rc-novo-grupo">
                <form method="POST" action="{{ route('recados.grupo') }}" class="card card-body">@csrf
                    <input name="nome" class="form-control form-control-sm mb-2" required maxlength="120" placeholder="Nome do grupo (ex.: Diretoria, Diretores das regionais)">
                    <div class="row row-cols-1 row-cols-md-3 small" style="max-height: 220px; overflow-y: auto">
                        @foreach ($equipe as $p)<label class="col"><input type="checkbox" name="membros[]" value="{{ $p->id }}"> {{ $p->name }}</label>@endforeach
                    </div>
                    <div class="form-text">Os grupos de cada setor já existem sozinhos, com quem está no setor pelo Protocolo.</div>
                    <div class="text-end"><button class="btn btn-sm btn-primary">Criar grupo</button></div>
                </form>
            </div>
        @endif

        <div class="row g-3">
            <div class="col-md-4 {{ $aberta ? 'd-none d-md-block' : '' }}">
                <div class="list-group shadow-sm rc-lista">
                    @forelse ($conversas as $c)
                        <a href="{{ route('recados.index', ['c' => $c->id]) }}" class="list-group-item list-group-item-action rc-conv {{ $aberta && $aberta->id === $c->id ? 'active' : '' }}">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="fw-semibold text-truncate">
                                    <i class="bi {{ $c->tipo === 'direta' ? 'bi-person' : ($c->tipo === 'setor' ? 'bi-diagram-3' : 'bi-people') }}"></i>
                                    {{ $c->nomePara(auth()->user()) }} @if ($c->silenciada)<i class="bi bi-bell-slash text-muted" title="silenciada"></i>@endif
                                </span>
                                @if ($c->nao_lidos)<span class="badge rounded-pill text-bg-danger">{{ $c->nao_lidos }}</span>@endif
                            </div>
                            <div class="small text-muted text-truncate">{{ $c->previa }}</div>
                        </a>
                    @empty
                        <div class="list-group-item text-muted small">Nenhuma conversa ainda. Clique em "Nova conversa".</div>
                    @endforelse
                </div>
                <div class="mt-3">@include('app._notificacoes_celular', ['textoCelular' => 'Ative neste aparelho para receber o aviso de recado novo e de chamada por vídeo'])</div>
            </div>

            <div class="col-md-8">
                @if ($aberta)
                    <div class="card shadow-sm" id="rc" data-lista="{{ route('recados.lista', $aberta) }}" data-enviar="{{ route('recados.enviar', $aberta) }}" data-apagar="{{ route('recados.apagar', 0) }}" data-tipo="{{ $aberta->tipo }}">
                        <div class="card-header d-flex justify-content-between align-items-center" style="background:#0a499c;color:#fff">
                            <div><a href="{{ route('recados.index') }}" class="text-white d-md-none me-2"><i class="bi bi-arrow-left"></i></a>
                                <b>{{ $aberta->nomePara(auth()->user()) }}</b>
                                <div class="small">{{ $aberta->tipo === 'direta' ? 'Conversa direta' : $membrosAberta->count() . ' pessoas: ' . \Illuminate\Support\Str::limit($membrosAberta->pluck('name')->join(', '), 110) }}</div></div>
                            <div class="d-flex gap-1">
                                <form method="POST" action="{{ route('recados.silenciar', $aberta) }}">@csrf<input type="hidden" name="silenciar" value="{{ $aberta->silenciada ? 0 : 1 }}">
                                    <button class="btn btn-sm btn-light" title="{{ $aberta->silenciada ? 'Ligar avisos no celular' : 'Silenciar avisos no celular' }}"><i class="bi {{ $aberta->silenciada ? 'bi-bell' : 'bi-bell-slash' }}"></i></button></form>
                                @if ($aberta->tipo === 'grupo')<button class="btn btn-sm btn-light" data-bs-toggle="collapse" data-bs-target="#rc-membros" title="Pessoas do grupo"><i class="bi bi-people"></i></button>@endif
                            </div>
                        </div>
                        @if ($aberta->tipo === 'grupo')
                            <div class="collapse border-bottom p-2 small" id="rc-membros">
                                @foreach ($membrosAberta as $mb)
                                    <div class="d-flex justify-content-between">{{ $mb->name }}
                                        @if ($administra && $mb->id !== auth()->id())<form method="POST" action="{{ route('recados.membros', $aberta) }}">@csrf<input type="hidden" name="user_id" value="{{ $mb->id }}"><input type="hidden" name="acao" value="retirar"><button class="btn btn-link btn-sm p-0 text-danger">retirar</button></form>@endif
                                    </div>
                                @endforeach
                                @if ($administra)
                                    <form method="POST" action="{{ route('recados.membros', $aberta) }}" class="input-group input-group-sm mt-2">@csrf<input type="hidden" name="acao" value="incluir">
                                        <select name="user_id" class="form-select">@foreach ($equipe->reject(fn ($p) => $membrosAberta->contains('id', $p->id)) as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
                                        <button class="btn btn-outline-primary">Incluir</button></form>
                                @endif
                                <form method="POST" action="{{ route('recados.membros', $aberta) }}" class="mt-2" onsubmit="return confirm('Sair deste grupo?')">@csrf<input type="hidden" name="user_id" value="{{ auth()->id() }}"><input type="hidden" name="acao" value="retirar"><button class="btn btn-sm btn-outline-secondary">Sair do grupo</button></form>
                            </div>
                        @endif
                        <div class="card-body p-2">
                            <div id="rc-recados"><div class="text-muted small text-center">Carregando…</div></div>
                        </div>
                        <form class="card-footer" id="rc-form">
                            <div class="d-flex gap-2 align-items-end">
                                <textarea name="texto" id="rc-texto" class="form-control form-control-sm" rows="2" maxlength="4000" placeholder="Escreva o recado… (Enter envia; Shift+Enter pula linha)"></textarea>
                                <label class="btn btn-sm btn-outline-secondary mb-0" title="Anexar arquivo (PDF, imagem, documento até 10 MB)"><i class="bi bi-paperclip"></i><input type="file" name="anexo" id="rc-anexo" class="d-none" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.odt,.ods,.txt"></label>
                                <button class="btn btn-sm btn-primary"><i class="bi bi-send"></i></button>
                            </div>
                            <div class="d-flex justify-content-between small mt-1">
                                <label><input type="checkbox" name="importante" value="1" id="rc-importante"> Importante</label>
                                <span class="text-muted" id="rc-anexo-nome"></span>
                            </div>
                            <div class="form-text">Para citar um processo, escreva o número (ex.: 000123/2026): vira link. Evite copiar dados pessoais de associados no recado; cite o processo.</div>
                        </form>
                    </div>
                @else
                    <div class="card card-body text-center text-muted"><i class="bi bi-chat-dots fs-1"></i>Escolha uma conversa ao lado ou comece uma nova.</div>
                @endif
            </div>
        </div>
    </div>

    @if ($aberta)
    <script>
    (function () {
        const box = document.getElementById('rc'), D = box.dataset, CSRF = '{{ csrf_token() }}';
        const lista = document.getElementById('rc-recados');
        let ultimo = 0, lidoOutro = 0, primeira = true;
        const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
        const linkar = (txt, proc) => esc(txt).replace(/\b(\d{6}\/\d{4})\b/g, (n) => proc[n] ? '<a href="' + proc[n] + '" target="_blank">Processo ' + n + '</a>' : n)
            .replace(/\bhttps:\/\/[^\s<]+/g, (u) => '<a href="' + u + '" target="_blank" rel="noopener">' + u + '</a>');

        function desenhar(r, proc) {
            if (r.aviso) return '<div class="rc-aviso" data-id="' + r.id + '">' + esc(r.texto) + ' · ' + esc(r.hora) + '</div>';
            let h = '<div class="rc-msg' + (r.meu ? ' meu' : '') + (r.importante ? ' imp' : '') + '" data-id="' + r.id + '">';
            if (!r.meu && D.tipo !== 'direta') h += '<div class="rc-autor">' + esc(r.autor) + '</div>';
            if (r.importante) h += '<div class="small text-danger fw-semibold"><i class="bi bi-exclamation-circle"></i> Importante</div>';
            if (r.apagada) h += '<i class="text-muted">recado apagado</i>';
            else {
                if (r.texto) h += linkar(r.texto, proc);
                if (r.anexo) h += r.anexo.imagem ? '<div><a href="' + r.anexo.url + '" target="_blank"><img src="' + r.anexo.url + '" style="max-width:220px;max-height:180px;border-radius:6px;margin-top:4px"></a></div>'
                    : '<div><a href="' + r.anexo.url + '" target="_blank"><i class="bi bi-paperclip"></i> ' + esc(r.anexo.nome) + '</a></div>';
            }
            h += '<div class="rc-hora">' + esc(r.hora) + (r.meu && D.tipo === 'direta' ? ' <i class="bi bi-check2' + (r.id <= lidoOutro ? '-all text-primary' : '') + '" title="' + (r.id <= lidoOutro ? 'lido' : 'enviado') + '"></i>' : '')
                + (r.pode_apagar ? ' · <a href="#" class="rc-apagar text-danger" data-id="' + r.id + '">apagar</a>' : '') + '</div></div>';
            return h;
        }

        async function carregar() {
            try {
                const resp = await fetch(D.lista + '?depois=' + ultimo, {credentials: 'same-origin', headers: {Accept: 'application/json'}});
                if (!resp.ok) return;
                const j = await resp.json(); lidoOutro = j.lido_pelo_outro;
                if (primeira) { lista.innerHTML = j.recados.length ? '' : '<div class="text-muted small text-center" id="rc-vazio">Nenhum recado ainda. Escreva o primeiro.</div>'; }
                const perto = lista.scrollHeight - lista.scrollTop - lista.clientHeight < 80;
                if (j.recados.length) { const v = document.getElementById('rc-vazio'); if (v) v.remove(); }
                j.recados.forEach((r) => { lista.insertAdjacentHTML('beforeend', desenhar(r, j.processos)); ultimo = Math.max(ultimo, r.id); });
                // atualiza o "lido" dos meus recados
                if (D.tipo === 'direta') lista.querySelectorAll('.rc-msg.meu .bi-check2').forEach((i) => { if (parseInt(i.closest('.rc-msg').dataset.id, 10) <= lidoOutro) { i.className = 'bi bi-check2-all text-primary'; i.title = 'lido'; } });
                if (primeira || (j.recados.length && perto)) lista.scrollTop = lista.scrollHeight;
                primeira = false;
            } catch (e) {}
        }
        async function enviar(ev) {
            if (ev) ev.preventDefault();
            const f = new FormData(document.getElementById('rc-form'));
            if (!f.get('texto').trim() && !document.getElementById('rc-anexo').files.length) return;
            const resp = await fetch(D.enviar, {method: 'POST', credentials: 'same-origin', headers: {'X-CSRF-TOKEN': CSRF, Accept: 'application/json'}, body: f});
            const j = await resp.json().catch(() => ({}));
            if (!resp.ok) { alert(j.erro || j.message || 'Não foi possível enviar.'); return; }
            document.getElementById('rc-texto').value = ''; document.getElementById('rc-anexo').value = ''; document.getElementById('rc-anexo-nome').textContent = '';
            document.getElementById('rc-importante').checked = false; carregar();
        }
        document.getElementById('rc-form').addEventListener('submit', enviar);
        document.getElementById('rc-texto').addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); enviar(); } });
        document.getElementById('rc-anexo').addEventListener('change', (e) => { document.getElementById('rc-anexo-nome').textContent = e.target.files[0] ? '📎 ' + e.target.files[0].name : ''; });
        lista.addEventListener('click', async (e) => {
            const a = e.target.closest('.rc-apagar'); if (!a) return; e.preventDefault();
            if (!confirm('Apagar este recado para todos?')) return;
            await fetch(D.apagar.replace(/\/0\/apagar$/, '/' + a.dataset.id + '/apagar'), {method: 'POST', credentials: 'same-origin', headers: {'X-CSRF-TOKEN': CSRF, Accept: 'application/json'}});
            const m = lista.querySelector('.rc-msg[data-id="' + a.dataset.id + '"]'); if (m) { m.innerHTML = '<i class="text-muted">recado apagado</i>'; }
        });
        carregar(); setInterval(() => { if (!document.hidden) carregar(); }, 4000);
    })();
    </script>
    @endif
@endsection
