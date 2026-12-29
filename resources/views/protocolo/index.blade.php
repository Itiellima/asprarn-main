@extends('layouts.main')

@section('title', 'ASPRA-RN - Protocolo')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h3 class="mb-1">Protocolo ASPRA</h3>
                <p class="text-muted small mb-0">Processos e documentos da associação. Cada setor tem a sua caixa; o histórico de tudo fica no processo.</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('protocolo.paraAssinar') }}" class="btn btn-outline-success"><i class="bi bi-pen me-1"></i> Para assinar
                    @if ($paraAssinar)<span class="badge bg-success">{{ $paraAssinar }}</span>@endif</a>
                <a href="{{ route('protocolo.index', ['aba' => 'acompanhamento']) }}" class="btn btn-outline-warning"><i class="bi bi-star me-1"></i> Acompanhamento especial</a>
                @if ($temDesignacao)
                    <a href="{{ route('protocolo.index', ['aba' => 'designados']) }}" class="btn btn-outline-dark"><i class="bi bi-people me-1"></i> Fui designado(a)</a>
                @endif
                @hasanyrole('presidente|presidente_deliberativo|admin')
                    <a href="{{ route('protocolo.config') }}" class="btn btn-outline-secondary"><i class="bi bi-gear me-1"></i> Configurar</a>
                @endhasanyrole
                @if ($unidade)
                    <a href="{{ route('protocolo.create') }}" class="btn btn-primary"><i class="bi bi-folder-plus me-1"></i> Abrir processo</a>
                @endif
            </div>
        </div>

        <div class="row g-2 align-items-center mb-3">
            <div class="col-md-5">
                @if ($minhas->count() > 1 || $presidencia)
                    <form action="{{ route('protocolo.trocarUnidade') }}" method="POST" class="d-flex gap-2 align-items-center">
                        @csrf
                        <label class="small text-muted text-nowrap">Caixa:</label>
                        <select name="unidade_id" class="form-select form-select-sm" onchange="this.form.submit()">
                            @if ($presidencia)
                                <option value="todos" @selected($visao === 'todos')>Todos os setores (Presidência – supervisão)</option>
                            @endif
                            @if ($minhas->count() > 1)
                                <option value="meus" @selected($visao === 'meus')>Todos os meus setores</option>
                            @endif
                            @foreach ($minhas as $m)
                                <option value="{{ $m->id }}" @selected($visao === 'setor' && $unidade?->id === $m->id)>{{ $m->rotulo() }}</option>
                            @endforeach
                        </select>
                    </form>
                @elseif ($unidade)
                    <span class="small text-muted">Setor:</span> <strong>{{ $unidade->rotulo() }}</strong>
                @else
                    <span class="small text-warning">Você não está em nenhum setor: pode pesquisar processos, mas não tramitar.</span>
                @endif
                @if ($unidade && \Illuminate\Support\Facades\Route::has('protocolo.timbre.edit'))
                    <a href="{{ route('protocolo.timbre.edit', $unidade) }}" class="small ms-2" title="Cabeçalho e rodapé dos documentos deste setor"><i class="bi bi-file-earmark-richtext"></i> Timbre do setor</a>
                @endif
            </div>
            <div class="col-md-7">
                <form action="{{ route('protocolo.index') }}" method="GET" class="d-flex gap-2">
                    <input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Pesquisar por número, assunto, nome ou CPF do interessado">
                    <button class="btn btn-sm btn-outline-primary"><i class="bi bi-search"></i></button>
                    @if ($aba === 'pesquisa') <a href="{{ route('protocolo.index') }}" class="btn btn-sm btn-outline-secondary text-nowrap">Voltar à caixa</a> @endif
                </form>
            </div>
        </div>

        @if ($listaTitulo)
            <h5 class="mb-2">{{ $listaTitulo }}</h5>
        @endif

        @if ($aba !== 'pesquisa' && $presidencia)
            <p class="small text-muted mb-2"><i class="bi bi-shield-check"></i> O Presidente Executivo supervisiona todos os órgãos e fiscaliza a Diretoria Executiva (Estatuto, art. 33, "e" e "f"): por isso vê todos os processos, inclusive os sigilosos.
                <a href="{{ route('protocolo.index', ['aba' => 'pesquisa']) }}">Ver também os concluídos</a>.</p>
        @endif

        @if ($aba !== 'pesquisa' && $contagem)
            <div class="row g-2 mb-3 small">
                <div class="col-4"><div class="border rounded p-2 bg-light"><strong class="text-primary">{{ $contagem['recebidos'] }}</strong> não recebido(s)</div></div>
                <div class="col-4"><div class="border rounded p-2 bg-light"><strong class="text-danger">{{ $contagem['atrasados'] }}</strong> com prazo vencido</div></div>
                <div class="col-4"><div class="border rounded p-2 bg-light"><strong class="text-warning">{{ $contagem['interessado'] }}</strong> aguardando o interessado</div></div>
            </div>
        @endif

        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Processo</th>
                            @if ($aba !== 'pesquisa' && $visao !== 'setor')<th>Setor</th>@endif
                            <th>Tipo / assunto</th>
                            <th>Interessado</th>
                            <th>{{ $aba === 'pesquisa' ? 'Aberto em' : 'Chegou / prazo' }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($processos as $p)
                            @php $pv = $p->pivotAqui ?? null; $vencido = $pv && $pv->prazo && \Carbon\Carbon::parse($pv->prazo)->isPast(); @endphp
                            <tr class="{{ $pv && !$pv->recebido_em ? 'fw-semibold' : '' }}">
                                <td class="text-nowrap">
                                    <a href="{{ route('protocolo.show', $p) }}">{{ $p->numero }}</a>
                                    @if ($p->nivel_acesso !== 'publico')
                                        <i class="bi {{ $p->nivel_acesso === 'sigiloso' ? 'bi-lock-fill text-danger' : 'bi-lock text-muted' }}" title="{{ $p->nivelDescricao() }}"></i>
                                    @endif
                                    @if ($anotacoes->has($p->id))
                                        <i class="bi bi-sticky-fill {{ $anotacoes[$p->id] ? 'text-danger' : 'text-warning' }}" title="Tem anotação do setor"></i>
                                    @endif
                                    <div><span class="badge bg-{{ $p->statusCor() }}">{{ $p->statusDescricao() }}</span>
                                        @if ($p->aguardando_interessado)<span class="badge bg-warning text-dark">aguardando interessado</span>@endif</div>
                                </td>
                                @if ($aba !== 'pesquisa' && $visao !== 'setor')
                                    <td class="small"><span class="badge bg-light text-dark border">{{ $p->setorAqui->sigla }}</span>@if ($p->aberto_pelo_associado)<div class="text-muted">pedido do associado</div>@endif</td>
                                @endif
                                <td class="small"><div class="text-muted">{{ $p->tipo->nome }}</div>{{ $p->assunto }}</td>
                                <td class="small">{{ $p->nomeInteressado() ?? '—' }}</td>
                                <td class="small text-nowrap">
                                    @if ($pv)
                                        {{ \Carbon\Carbon::parse($pv->enviado_em)->format('d/m/Y H:i') }}
                                        @if (!$pv->recebido_em)<span class="badge bg-primary">novo</span>@endif
                                        @if ($pv->prazo)<div class="{{ $vencido ? 'text-danger fw-semibold' : 'text-muted' }}">prazo {{ \Carbon\Carbon::parse($pv->prazo)->format('d/m/Y') }}</div>@endif
                                    @else
                                        {{ $p->created_at->format('d/m/Y') }}
                                        <div class="text-muted">em: {{ $p->abertoEm->pluck('sigla')->join(', ') ?: 'concluído' }}</div>
                                    @endif
                                </td>
                                <td class="text-end"><a href="{{ route('protocolo.show', $p) }}" class="btn btn-sm btn-outline-primary">Abrir</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">{{ $aba === 'pesquisa' ? 'Nenhum processo encontrado.' : ($visao === 'setor' ? 'Nenhum processo aberto neste setor.' : 'Nenhum processo aberto nesses setores.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($aba === 'pesquisa')<div class="mt-3">{{ $processos->links('pagination::bootstrap-5') }}</div>@endif
    </div>
@endsection
