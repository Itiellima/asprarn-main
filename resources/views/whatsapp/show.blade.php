@extends('layouts.main')

@section('title', 'ASPRA-RN - ' . $c->numero)

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
                <div class="small"><a href="{{ route('atendimento.index') }}">Atendimento WhatsApp</a> / {{ $c->numero }}</div>
                <h4 class="mb-0">{{ $c->associado?->nome ?? $c->nome_contato ?? $c->telefoneFormatado() }}</h4>
                @if ($c->chamar_de)<div class="small"><i class="bi bi-chat-heart"></i> Prefere ser chamado(a) de <b>{{ $c->chamar_de }}</b></div>@endif
                <div class="small text-muted">{{ $c->telefoneFormatado() }} · número {{ $c->canal->nome }}{{ $c->fila ? ' · setor ' . $c->fila->nome : '' }}{{ $c->atendente ? ' · com ' . $c->atendente->name : '' }}</div>
            </div>
            <span class="badge bg-{{ $c->statusCor() }} fs-6">{{ $c->statusDescricao() }}</span>
        </div>

        @if (session('success'))<div class="alert alert-success py-2">{{ session('success') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger py-2">{{ session('error') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

        <div class="row g-3">
            <div class="col-lg-8">
                <div class="card shadow-sm">
                    <div id="mensagens" class="card-body" style="background:#efeae2;height:58vh;overflow-y:auto">
                        @include('whatsapp._mensagens')
                    </div>
                    @if ($c->aberta())
                        <div class="card-footer">
                            @if ($c->status !== 'atendimento' || (int) $c->atendente_id !== auth()->id())
                                <form method="POST" action="{{ route('atendimento.assumir', $c) }}" class="mb-2">@csrf
                                    <button class="btn btn-success btn-sm"><i class="bi bi-hand-index me-1"></i> {{ $c->atendente_id ? 'Assumir no lugar de ' . $c->atendente->name : 'Assumir este atendimento' }}</button>
                                    <span class="small text-muted ms-2">O associado recebe: "Olá! Meu nome é {{ auth()->user()->name }}…"</span>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('atendimento.responder', $c) }}" class="d-flex gap-2">@csrf
                                <textarea name="texto" rows="2" class="form-control" placeholder="Escreva a resposta. O associado vê o seu nome e o setor no começo da mensagem." required></textarea>
                                <button class="btn btn-primary"><i class="bi bi-send"></i></button>
                            </form>
                            <div class="small text-muted mt-1">Sai como: <strong>{{ auth()->user()->name }}{{ $c->fila ? ' – ' . $c->fila->nome : '' }}</strong></div>
                            <div class="mt-2">@include('ia._botao', ['funcao' => 'sugerir_resposta', 'rotulo' => 'Sugerir resposta com IA', 'contextoTipo' => 'whatsapp_conversa', 'contextoId' => $c->id,
                                'alvo' => 'campo:form[action="' . route('atendimento.responder', $c) . '"] textarea[name=texto]', 'pedeInstrucao' => true, 'placeholder' => 'O que você quer dizer (opcional)'])</div>
                        </div>
                    @endif
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card shadow-sm mb-3"><div class="card-body small">
                    <div class="fw-semibold mb-1">Associado</div>
                    @if ($c->associado)
                        <a href="{{ route('associado.show', $c->associado->id) }}" target="_blank">{{ $c->associado->nome }}</a>
                        @if ($c->origem === 'site')<div class="small text-success"><i class="bi bi-check-circle"></i> {{ $c->user_id ? 'Identificado pelo login no sistema' : 'Identificado pelo CPF informado no chat' }}</div>@endif
                        <div class="text-muted">CPF {{ $c->associado->cpf }}{{ $c->associado->desfiliado_em ? ' · desfiliado em ' . $c->associado->desfiliado_em->format('d/m/Y') : '' }}</div>
                    @else
                        @if ($c->origem === 'site' && $c->cpf_contato)
                            <div class="text-muted mb-1">{{ $c->nome_contato }} informou o CPF {{ preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $c->cpf_contato) }}, que <b>não</b> está no cadastro de associados (pode ser visitante ou futuro associado).</div>
                        @else
                        <div class="text-muted mb-1">Número não encontrado no cadastro (ou mais de um associado com ele). Pergunte o CPF e identifique:</div>
                        @endif
                    @endif
                    @if ($c->aberta())
                        <form method="POST" action="{{ route('atendimento.vincular', $c) }}" class="d-flex gap-1 mt-1">@csrf
                            <input name="cpf" class="form-control form-control-sm" placeholder="CPF do associado" required>
                            <button class="btn btn-sm btn-outline-primary">{{ $c->associado ? 'Trocar' : 'Identificar' }}</button>
                        </form>
                    @endif
                </div></div>

                @if ($c->aberta())
                    <div class="card shadow-sm mb-3"><div class="card-body">
                        <form method="POST" action="{{ route('atendimento.transferir', $c) }}" class="mb-3">@csrf
                            <label class="form-label small fw-semibold">Transferir</label>
                            <select name="destino" class="form-select form-select-sm mb-1" required>
                                <option value="">Para…</option>
                                <optgroup label="Setor (entra na fila)">@foreach ($filas as $f)@continue($f->id === $c->fila_id)<option value="setor:{{ $f->id }}">{{ $f->nome }}</option>@endforeach</optgroup>
                                <optgroup label="Pessoa do setor">@foreach ($colegas as $u)@continue($u->id === auth()->id())<option value="pessoa:{{ $u->id }}">{{ $u->name }}</option>@endforeach</optgroup>
                            </select>
                            <input name="motivo" class="form-control form-control-sm mb-1" placeholder="Motivo (só a equipe vê)">
                            <button class="btn btn-sm btn-outline-primary w-100">Transferir</button>
                        </form>
                        <form method="POST" action="{{ route('atendimento.nota', $c) }}" class="mb-3">@csrf
                            <label class="form-label small fw-semibold">Nota interna</label>
                            <textarea name="texto" rows="2" class="form-control form-control-sm mb-1" placeholder="Só a equipe vê" required></textarea>
                            <button class="btn btn-sm btn-outline-secondary w-100">Anotar</button>
                        </form>
                        <form method="POST" action="{{ route('atendimento.encerrar', $c) }}" onsubmit="return confirm('Encerrar este atendimento? O associado recebe a mensagem de encerramento.')">@csrf
                            <button class="btn btn-sm btn-outline-danger w-100">Encerrar atendimento</button>
                        </form>
                    </div></div>
                @endif

                @if ($c->caso || str_contains(mb_strtolower((string) $c->fila?->nome), 'juríd'))
                    @include('juridico._abrir_caso', ['caso' => $c->caso, 'acao' => route('juridico.caso.conversa', $c), 'titulo' => null])
                @endif

                @if ($anteriores->isNotEmpty())
                    <div class="card shadow-sm"><div class="card-body small">
                        <div class="fw-semibold mb-1">Atendimentos anteriores deste número</div>
                        @foreach ($anteriores as $a)
                            <div><a href="{{ route('atendimento.show', $a) }}">{{ $a->numero }}</a> · {{ $a->created_at->format('d/m/Y') }} · {{ $a->statusDescricao() }}</div>
                        @endforeach
                    </div></div>
                @endif
            </div>
        </div>
    </div>

    <script>
        (() => {
            const caixa = document.getElementById('mensagens');
            caixa.scrollTop = caixa.scrollHeight;
            let ultima = {{ (int) $c->mensagens->last()?->id }};
            @if ($c->aberta())
            setInterval(async () => {
                try {
                    const r = await fetch('{{ route('atendimento.mensagens', $c) }}', {headers: {'Accept': 'application/json'}});
                    if (!r.ok) return;
                    const d = await r.json();
                    if (d.ultima !== ultima) {
                        const noFim = caixa.scrollHeight - caixa.scrollTop - caixa.clientHeight < 80;
                        caixa.innerHTML = d.html; ultima = d.ultima;
                        if (noFim) caixa.scrollTop = caixa.scrollHeight;
                    }
                    if (d.status === 'encerrada') location.reload();
                } catch (e) {}
            }, 5000);
            @endif
        })();
    </script>
@endsection
