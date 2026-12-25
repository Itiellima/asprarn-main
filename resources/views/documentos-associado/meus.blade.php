@extends('layouts.main')

@section('title', 'ASPRA-RN - Meus documentos')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <h3 class="mb-1">Meus documentos</h3>
        <p class="text-muted small">Declarações e documentos da ASPRA. Os que precisam de autorização são liberados pela Presidência ou pelo diretor responsável; você é avisado aqui quando puder baixar.</p>

        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        <div class="row g-4">
            <div class="col-lg-6">
                <div class="card shadow-sm">
                    <div class="card-header bg-primary text-white"><strong>Pedir um documento</strong></div>
                    <ul class="list-group list-group-flush">
                        @forelse ($tipos as $t)
                            <li class="list-group-item">
                                <form method="POST" action="{{ route('meus-documentos.pedir', $t) }}">
                                    @csrf
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <div>
                                            <div class="fw-semibold">{{ $t->nome }}</div>
                                            <div class="small text-muted">{{ $t->descricao }} @if ($t->exige_autorizacao)<span class="badge bg-light text-dark border"><i class="bi bi-shield-check"></i> precisa de autorização</span>@endif</div>
                                        </div>
                                        <button class="btn btn-sm btn-primary text-nowrap">{{ $t->exige_autorizacao ? 'Pedir' : 'Gerar' }}</button>
                                    </div>
                                    @if ($t->exige_autorizacao)
                                        <input name="finalidade" class="form-control form-control-sm mt-2" maxlength="300" placeholder="Para que você precisa? (opcional)">
                                    @endif
                                </form>
                            </li>
                        @empty
                            <li class="list-group-item text-muted small">Nenhum documento disponível no momento.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card shadow-sm">
                    <div class="card-header"><strong>Meus pedidos</strong></div>
                    <ul class="list-group list-group-flush">
                        @forelse ($pedidos as $p)
                            <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                                <div>
                                    <div class="fw-semibold">{{ $p->tipo->nome }}</div>
                                    <div class="small text-muted">Pedido em {{ $p->created_at->format('d/m/Y H:i') }}
                                        @if ($p->status === 'autorizado' && $p->valido_ate) · baixar até {{ $p->valido_ate->format('d/m/Y') }}@endif
                                        @if ($p->status === 'recusado' && $p->observacao)<br>Motivo: {{ $p->observacao }}@endif</div>
                                </div>
                                @if ($p->podeBaixar())
                                    <a href="{{ route('meus-documentos.baixar', $p) }}" target="_blank" class="btn btn-sm btn-success"><i class="bi bi-download"></i> Baixar</a>
                                @else
                                    <span class="badge bg-{{ ['pendente' => 'warning text-dark', 'autorizado' => 'secondary', 'recusado' => 'danger', 'cancelado' => 'secondary'][$p->status] }}">{{ $p->status === 'autorizado' ? 'Prazo encerrado' : \App\Models\DocumentoAssociadoPedido::STATUS[$p->status] }}</span>
                                @endif
                            </li>
                        @empty
                            <li class="list-group-item text-muted small">Você ainda não pediu documentos.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection
