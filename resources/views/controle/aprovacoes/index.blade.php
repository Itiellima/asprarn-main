@extends('layouts.main')

@section('title', 'ASPRA-RN - Autorizações')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <h3 class="mb-1">Autorizações do presidente</h3>
        <p class="text-muted small mb-3">
            Mudar perfis ou a regional de um usuário, apagar usuário e apagar associado dependem da autorização do presidente.
            Para autorizar, o presidente confirma a própria senha.
        </p>

        @if (session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
        @if (session('error')) <div class="alert alert-danger">{{ session('error') }}</div> @endif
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
                        @if ($ehPresidente)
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
    </div>
@endsection
