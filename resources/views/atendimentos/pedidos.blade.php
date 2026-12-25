@extends('layouts.main')

@section('title', 'ASPRA-RN - Pedidos de atendimento')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4">
        <a href="{{ route('atendimentos.index') }}" class="small">← Agenda</a>
        <h3 class="mt-2">Pedidos de atendimento dos associados</h3>
        <p class="small text-muted">Feitos pela Minha Página. Clique em "Marcar" para escolher dia, hora e advogado na agenda; o associado é avisado. Se não for caso de atendimento, responda.</p>
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        <div class="card shadow-sm mb-4"><ul class="list-group list-group-flush small">
            @forelse ($pendentes as $p)
                <li class="list-group-item">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <div><strong>{{ $p->associado?->nome }}</strong> · {{ \App\Models\AtendimentoPedido::AREAS[$p->area] ?? $p->area }} · {{ $p->modalidade }}{{ $p->para ? ' · para ' . $p->para : '' }}
                            <div>{{ $p->assunto }}</div><div class="text-muted">{{ $p->preferencia ? 'Prefere: ' . $p->preferencia . ' · ' : '' }}Tel.: {{ $p->telefone ?: ($p->associado?->contato?->tel_celular ?? '—') }} · pedido em {{ $p->created_at->format('d/m/Y H:i') }}</div></div>
                        <div class="d-flex gap-1 align-items-start">
                            <a href="{{ route('atendimentos.create', ['associado' => $p->associado_id, 'pedido' => $p->id]) }}" class="btn btn-sm btn-success">Marcar</a>
                            <form method="POST" action="{{ route('atendimentos.pedidos.responder', $p) }}" class="d-flex gap-1">@csrf<input name="resposta" class="form-control form-control-sm" placeholder="Responder sem marcar" required minlength="5" maxlength="500"><button class="btn btn-sm btn-outline-secondary">Enviar</button></form>
                        </div>
                    </div>
                </li>
            @empty<li class="list-group-item text-muted">Nenhum pedido aguardando.</li>@endforelse
        </ul></div>
        <h6>Tratados recentemente</h6>
        <ul class="list-group small">@foreach ($recentes as $p)<li class="list-group-item">{{ $p->associado?->nome }} · {{ \App\Models\AtendimentoPedido::STATUS[$p->status] }}{{ $p->atendimento ? ' para ' . $p->atendimento->data_hora->format('d/m/Y H:i') : '' }}{{ $p->resposta ? ' · ' . $p->resposta : '' }}</li>@endforeach</ul>
    </div>
@endsection
