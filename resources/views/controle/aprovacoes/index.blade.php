@extends('layouts.main')

@section('title', 'ASPRA-RN - Autorizações')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <h3 class="mb-1">Autorizações</h3>
        <p class="text-muted small mb-3">
            Mudar perfis ou a regional de um usuário, apagar usuário, apagar associado, desfiliar, refiliar e a filiação feita pelo site dependem de autorização.
            Autorizam o Presidente Executivo e o Presidente do Conselho Deliberativo (Estatuto, art. 14, §5º) ou quem eles delegarem, por tipo de pedido.
            O cargo no Conselho Fiscal é autorizado pelo Presidente do Conselho Fiscal e, na falta dele, pelo Presidente do Conselho Deliberativo.
            Quem autoriza confirma a própria senha; ninguém autoriza o próprio pedido.
        </p>

        @if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif

        @unless ($existePresidente)
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle me-1"></i>
                Ainda não há presidente cadastrado: as ações sensíveis são executadas direto, sem pedir autorização.
                Para ativar o controle, dê o perfil <strong>presidente</strong> ao usuário do presidente em
                <a href="{{ route('usuarios.index') }}">Controle de Acesso</a>.
            </div>
        @endunless

        <div class="btn-group mb-3 flex-wrap" role="group" aria-label="Filtrar pedidos">
            @foreach (['pendente' => 'Pendentes', 'aprovada' => 'Autorizadas', 'recusada' => 'Recusadas', 'todas' => 'Todas'] as $chave => $nome)
                <a class="btn btn-sm {{ $status === $chave ? 'btn-primary' : 'btn-outline-primary' }}"
                    href="{{ route('aprovacoes.index', ['status' => $chave]) }}">{{ $nome }}</a>
            @endforeach
        </div>

        @forelse ($aprovacoes as $aprovacao)
            <div class="card shadow-sm mb-3 {{ $aprovacao->pendente() ? 'border-warning' : '' }}">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <div>
                            <span class="badge bg-light text-dark border">{{ $aprovacao->tipoDescricao() }}</span>
                            <div class="fw-semibold mt-1">{{ ucfirst($aprovacao->descricao) }}</div>
                            <small class="text-muted">
                                Pedido nº {{ $aprovacao->id }} por {{ $aprovacao->solicitante?->name ?? '—' }}
                                em {{ $aprovacao->created_at->format('d/m/Y \à\s H:i') }}
                            </small>
                            @if ($aprovacao->justificativa)
                                <div class="small mt-1"><i class="bi bi-chat-left-text me-1"></i>{{ $aprovacao->justificativa }}</div>
                            @endif
                            @if ($aprovacao->tipo === 'associado_filiacao' && ($aprovacao->dados['pedido_id'] ?? null))
                                <a href="{{ route('filiacoes.show', $aprovacao->dados['pedido_id']) }}" class="btn btn-sm btn-outline-primary mt-2">
                                    <i class="bi bi-person-vcard me-1"></i> Conferir os dados do pedido
                                </a>
                            @endif
                        </div>
                        <div class="text-end">
                            <span class="badge bg-{{ $aprovacao->statusCor() }}">{{ $aprovacao->statusDescricao() }}</span>
                            @if ($aprovacao->decidido_em)
                                <div class="small text-muted mt-1">
                                    {{ $aprovacao->decisor?->name }} em {{ $aprovacao->decidido_em->format('d/m/Y H:i') }}
                                </div>
                            @endif
                            @if ($aprovacao->motivo_decisao)
                                <div class="small mt-1">Motivo: {{ $aprovacao->motivo_decisao }}</div>
                            @endif
                            @if ($aprovacao->erro)
                                <div class="small text-danger mt-1">{{ $aprovacao->erro }}</div>
                            @endif
                        </div>
                    </div>

                    @if ($aprovacao->pendente())
                        <hr>
                        @if (in_array($aprovacao->tipo, $decide, true) && $aprovacao->solicitado_por !== auth()->id())
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <form action="{{ route('aprovacoes.aprovar', $aprovacao) }}" method="POST" class="d-flex gap-2">
                                        @csrf
                                        <input type="text" name="motivo" class="form-control form-control-sm" placeholder="Observação (opcional)">
                                        <button class="btn btn-success btn-sm text-nowrap"><i class="bi bi-check-lg me-1"></i>Autorizar</button>
                                    </form>
                                </div>
                                <div class="col-md-6">
                                    <form action="{{ route('aprovacoes.recusar', $aprovacao) }}" method="POST" class="d-flex gap-2">
                                        @csrf
                                        <input type="text" name="motivo" class="form-control form-control-sm" placeholder="Motivo da recusa" required>
                                        <button class="btn btn-outline-danger btn-sm text-nowrap"><i class="bi bi-x-lg me-1"></i>Recusar</button>
                                    </form>
                                </div>
                            </div>
                        @elseif ($aprovacao->solicitado_por === auth()->id())
                            <form action="{{ route('aprovacoes.cancelar', $aprovacao) }}" method="POST" class="text-end"
                                onsubmit="return confirm('Cancelar este pedido?')">
                                @csrf
                                <button class="btn btn-outline-secondary btn-sm">Cancelar pedido</button>
                            </form>
                        @endif
                    @endif
                </div>
            </div>
        @empty
            <div class="text-center text-muted py-5">Nenhum pedido aqui.</div>
        @endforelse

        {{ $aprovacoes->links('pagination::bootstrap-5') }}

        @if ($ehPresidente)
            @php
                $tiposDelegaveis = \App\Models\AprovacaoDelegacao::tiposDelegaveis();
                $equipe = \App\Models\User::role(['moderador', 'financeiro', 'admin', 'presidente_deliberativo', 'presidente'])->orderBy('name')->get(['id', 'name'])
                    ->reject(fn ($u) => $u->autorizaSozinho());
            @endphp
            <div class="card shadow-sm mt-4">
                <div class="card-header"><strong><i class="bi bi-person-check me-1"></i>Delegação das autorizações</strong>
                    <div class="small text-muted">Quem o presidente escolher passa a autorizar, no lugar dele, os tipos de pedido marcados. Fica na auditoria.</div></div>
                <div class="card-body">
                    @forelse ($delegacoes as $userId => $lista)
                        <div class="mb-2"><strong>{{ $lista->first()->user?->name }}</strong>:
                            {{ $lista->map(fn ($d) => \App\Models\Aprovacao::TIPOS[$d->tipo] ?? $d->tipo)->join(', ') }}
                            <span class="small text-muted">· desde {{ $lista->min('created_at')->format('d/m/Y') }}</span></div>
                    @empty
                        <p class="text-muted small">Ninguém tem autorização delegada.</p>
                    @endforelse
                    <hr>
                    <form action="{{ route('aprovacoes.delegar') }}" method="POST" class="row g-2">
                        @csrf
                        <div class="col-md-4">
                            <label class="form-label small">Usuário</label>
                            <select name="user_id" class="form-select form-select-sm" required>
                                <option value="">Escolha…</option>
                                @foreach ($equipe as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small">Pode autorizar</label>
                            <div>
                                @foreach ($tiposDelegaveis as $chave => $nome)
                                    <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="tipos[]" value="{{ $chave }}" id="dt-{{ $chave }}">
                                        <label class="form-check-label small" for="dt-{{ $chave }}">{{ $nome }}</label></div>
                                @endforeach
                            </div>
                            <div class="form-text">Salvar sem nada marcado retira a delegação do usuário. A lista substitui o que ele tinha antes.</div>
                        </div>
                        <div class="col-md-9"><input name="observacao" class="form-control form-control-sm" placeholder="Observação (ex.: portaria nº, período de férias)"></div>
                        <div class="col-md-3"><button class="btn btn-primary btn-sm w-100">Salvar delegação</button></div>
                    </form>
                </div>
            </div>
        @endif
    </div>
@endsection
