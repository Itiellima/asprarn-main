@extends('layouts.main')

@section('title', 'ASPRA-RN - Plantão')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h3 class="mb-0"><i class="bi bi-shield-plus"></i> Plantão</h3>
                <small class="text-muted">Atendimentos fora do expediente (segunda a sexta, das 8h às 16h). Depois do plantão, cada caso é distribuído a um advogado ou a um setor.</small>
            </div>
            <div class="text-end">
                @if ($foraDoExpediente)<span class="badge bg-warning text-dark mb-1">Agora: fora do expediente{{ $hojeFeriado ? ' – ' . $hojeFeriado : '' }}</span>@else<span class="badge bg-success mb-1">Agora: expediente normal</span>@endif
                <div>
                    @if ($deServico)
                        <form method="POST" action="{{ route('plantao.sair') }}" class="d-inline">@csrf <button class="btn btn-outline-danger btn-sm"><i class="bi bi-box-arrow-right"></i> Sair do plantão</button></form>
                    @else
                        <form method="POST" action="{{ route('plantao.entrar') }}" class="d-inline">@csrf <button class="btn btn-primary btn-sm"><i class="bi bi-shield-check"></i> Entrar de plantão</button></form>
                    @endif
                </div>
            </div>
        </div>
        @if ($deServico)
            @include('app._notificacoes_celular', ['textoCelular' => 'Você está de plantão: ative neste aparelho para receber as chamadas por vídeo dos associados'])
        @endif

        <div class="row g-3">
            <div class="col-lg-4">
                <div class="card shadow-sm mb-3">
                    <div class="card-header"><strong>De plantão agora</strong></div>
                    <ul class="list-group list-group-flush">
                        @forelse ($plantonistas as $p)
                            <li class="list-group-item"><i class="bi bi-person-badge text-success"></i> {{ $p->name }} @if ($p->id === $u->id)<span class="badge bg-success">você</span>@endif</li>
                        @empty
                            <li class="list-group-item text-muted">Ninguém de plantão neste momento.</li>
                        @endforelse
                    </ul>
                </div>

                <div class="card shadow-sm mb-3">
                    <div class="card-header"><strong>Escala</strong></div>
                    <ul class="list-group list-group-flush small">
                        @forelse ($escala as $e)
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <span><b>{{ $e->usuario?->name }}</b><br>{{ $e->inicio->format('d/m H:i') }} – {{ $e->fim ? $e->fim->format('d/m H:i') : 'até sair' }}
                                    {{ $e->origem === 'botao' ? '(assumiu pelo botão)' : '' }}@if ($e->observacao)<br><span class="text-muted">{{ $e->observacao }}</span>@endif</span>
                                @if ($gerencia && (!$e->fim || $e->fim->isFuture()))
                                    <form method="POST" action="{{ route('plantao.escala.tirar', $e) }}">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0" title="Tirar da escala"><i class="bi bi-x-circle"></i></button></form>
                                @endif
                            </li>
                        @empty
                            <li class="list-group-item text-muted">Nenhum plantão na escala.</li>
                        @endforelse
                    </ul>
                    @if ($gerencia)
                        <form method="POST" action="{{ route('plantao.escalar') }}" class="card-body border-top">@csrf
                            <label class="form-label small fw-semibold mb-1">Escalar alguém da equipe</label>
                            <select name="user_id" class="form-select form-select-sm mb-1" required><option value="">Quem…</option>@foreach ($equipe as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
                            <div class="d-flex gap-1 mb-1"><input type="datetime-local" name="inicio" class="form-control form-control-sm" required><input type="datetime-local" name="fim" class="form-control form-control-sm" required></div>
                            <input name="observacao" class="form-control form-control-sm mb-1" maxlength="255" placeholder="Observação (opcional)">
                            <button class="btn btn-outline-primary btn-sm w-100">Incluir na escala</button>
                        </form>
                    @endif
                </div>
                <div class="card shadow-sm mb-3">
                    <div class="card-header d-flex justify-content-between align-items-center"><strong>Feriados de {{ $anoFeriados }}</strong>
                        <span class="small"><a href="{{ route('plantao.index', ['ano' => $anoFeriados - 1]) }}">&laquo; {{ $anoFeriados - 1 }}</a> · <a href="{{ route('plantao.index', ['ano' => $anoFeriados + 1]) }}">{{ $anoFeriados + 1 }} &raquo;</a></span></div>
                    <div class="card-body small py-2">Nesses dias o dia inteiro é plantão. Nacionais, do RN e de Natal, mais Carnaval e Corpus Christi.</div>
                    <ul class="list-group list-group-flush small" style="max-height: 260px; overflow:auto">
                        @foreach ($feriados as $data => $nome)
                            <li class="list-group-item py-1 d-flex justify-content-between"><span>{{ \Illuminate\Support\Carbon::parse($data)->locale('pt_BR')->isoFormat('DD/MM ddd') }} – {{ $nome }}</span>
                                @if ($gerencia && ($ajustes[$data] ?? null) === true)<form method="POST" action="{{ route('plantao.feriado.desfazer', $data) }}">@csrf @method('DELETE')<button class="btn btn-link btn-sm p-0 text-danger" title="Desfazer">x</button></form>@endif</li>
                        @endforeach
                        @foreach ($ajustes->filter(fn ($v) => !$v) as $data => $v)
                            <li class="list-group-item py-1 text-muted d-flex justify-content-between"><span><s>{{ \Illuminate\Support\Carbon::parse($data)->format('d/m') }}</s> – a ASPRA trabalha</span>
                                @if ($gerencia)<form method="POST" action="{{ route('plantao.feriado.desfazer', $data) }}">@csrf @method('DELETE')<button class="btn btn-link btn-sm p-0" title="Voltar a ser feriado">desfazer</button></form>@endif</li>
                        @endforeach
                    </ul>
                    @if ($gerencia)
                        <form method="POST" action="{{ route('plantao.feriado') }}" class="card-body border-top">@csrf
                            <div class="d-flex gap-1 mb-1"><input type="date" name="data" class="form-control form-control-sm" required><input name="nome" class="form-control form-control-sm" maxlength="120" required placeholder="Ex.: ponto facultativo"></div>
                            <div class="d-flex gap-1"><select name="sem_expediente" class="form-select form-select-sm"><option value="1">Sem expediente (plantão o dia todo)</option><option value="0">A ASPRA trabalha (tirar da lista)</option></select><button class="btn btn-outline-primary btn-sm">Salvar</button></div>
                        </form>
                    @endif
                </div>
            </div>

            <div class="col-lg-8">
                @if ($deServico || $gerencia)
                    <div class="card shadow-sm mb-3">
                        <div class="card-header"><a href="#registrar" data-bs-toggle="collapse" class="fw-semibold text-decoration-none"><i class="bi bi-plus-circle"></i> Registrar atendimento do plantão (telefone, presencial ou WhatsApp)</a></div>
                        <form method="POST" action="{{ route('plantao.registrar') }}" id="registrar" class="collapse card-body row g-2 {{ $errors->any() ? 'show' : '' }}">@csrf
                            <div class="col-md-3"><label class="form-label small mb-0">Canal</label><select name="canal" class="form-select form-select-sm">@foreach (\App\Models\Plantao\Caso::CANAIS as $k => $n)<option value="{{ $k }}" @selected(old('canal', 'telefone') === $k)>{{ $n }}</option>@endforeach</select></div>
                            <div class="col-md-5"><label class="form-label small mb-0">Nome de quem foi atendido</label><input name="nome" value="{{ old('nome') }}" class="form-control form-control-sm" required maxlength="150"></div>
                            <div class="col-md-2"><label class="form-label small mb-0">CPF</label><input name="cpf" value="{{ old('cpf') }}" class="form-control form-control-sm" maxlength="14"></div>
                            <div class="col-md-2"><label class="form-label small mb-0">Telefone</label><input name="telefone" value="{{ old('telefone') }}" class="form-control form-control-sm" maxlength="30"></div>
                            <div class="col-md-8"><label class="form-label small mb-0">Assunto</label><input name="assunto" value="{{ old('assunto') }}" class="form-control form-control-sm" required maxlength="200" placeholder="Ex.: prisão em flagrante, acidente em serviço…"></div>
                            <div class="col-md-4"><label class="form-label small mb-0">Quando</label><input type="datetime-local" name="atendido_em" value="{{ old('atendido_em', now()->format('Y-m-d\TH:i')) }}" class="form-control form-control-sm"></div>
                            <div class="col-md-6"><label class="form-label small mb-0">Relato</label><textarea name="relato" rows="3" class="form-control form-control-sm" maxlength="5000">{{ old('relato') }}</textarea></div>
                            <div class="col-md-6"><label class="form-label small mb-0">Providências tomadas no plantão</label><textarea name="providencias" rows="3" class="form-control form-control-sm" maxlength="3000">{{ old('providencias') }}</textarea></div>
                            <div class="col-12 d-flex justify-content-between align-items-center"><label class="small"><input type="checkbox" name="urgente" value="1" @checked(old('urgente'))> Urgente</label><button class="btn btn-primary btn-sm">Registrar</button></div>
                        </form>
                    </div>
                    @if ($conversas->isNotEmpty())
                        <div class="card shadow-sm mb-3">
                            <div class="card-header"><strong><i class="bi bi-whatsapp text-success"></i> Conversas do WhatsApp do Plantão ainda sem registro (últimos 7 dias)</strong></div>
                            <ul class="list-group list-group-flush small">
                                @foreach ($conversas as $c)
                                    <li class="list-group-item d-flex justify-content-between align-items-center"><span>{{ $c->nome_contato ?: $c->telefoneFormatado() }} · {{ $c->created_at->format('d/m H:i') }} · {{ $c->statusDescricao() }}</span>
                                        <form method="POST" action="{{ route('plantao.daConversa', $c) }}">@csrf<button class="btn btn-outline-success btn-sm py-0">Registrar como caso</button></form></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @endif

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="mb-0">{{ request('ver') === 'todos' ? 'Todos os casos do plantão' : 'Casos aguardando distribuição' }} @if ($aguardando)<span class="badge bg-danger">{{ $aguardando }}</span>@endif</h5>
                    <a href="{{ route('plantao.index', request('ver') === 'todos' ? [] : ['ver' => 'todos']) }}" class="small">{{ request('ver') === 'todos' ? 'Só os aguardando' : 'Ver todos' }}</a>
                </div>
                <div class="card shadow-sm">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light"><tr><th>Caso</th><th>Atendido</th><th>Canal</th><th>Atendido por</th><th>Situação</th><th></th></tr></thead>
                            <tbody>
                            @forelse ($casos as $c)
                                <tr>
                                    <td class="text-nowrap"><b>{{ $c->numero }}</b>@if ($c->urgente) <span class="badge bg-danger">urgente</span>@endif<br><span class="text-muted">{{ $c->atendido_em->format('d/m/Y H:i') }}</span></td>
                                    <td>{{ $c->nome }}<br><span class="text-muted">{{ \Illuminate\Support\Str::limit($c->assunto, 60) }}</span></td>
                                    <td>{{ $c->canalNome() }}</td>
                                    <td>{{ $c->atendente?->name ?? '—' }}</td>
                                    <td>
                                        @if ($c->status === 'aguardando')<span class="badge bg-warning text-dark">Aguardando distribuição</span>
                                        @elseif ($c->status === 'distribuido')<span class="badge bg-success">{{ $c->destino_tipo === 'advogado' ? 'Adv. ' . $c->advogado?->name : 'Setor ' . $c->setor?->sigla }}</span>
                                        @else<span class="badge bg-secondary">Arquivado</span>@endif
                                    </td>
                                    <td><a href="{{ route('plantao.caso', $c) }}" class="btn btn-sm {{ $gerencia && $c->status === 'aguardando' ? 'btn-primary' : 'btn-outline-primary' }}">{{ $gerencia && $c->status === 'aguardando' ? 'Distribuir' : 'Abrir' }}</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">Nenhum caso.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="mt-2">{{ $casos->links('pagination::bootstrap-5') }}</div>
            </div>
        </div>
    </div>
@endsection
