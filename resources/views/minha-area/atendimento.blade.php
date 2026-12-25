@extends('layouts.main')

@section('title', 'ASPRA-RN - Marcar atendimento')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4" style="max-width: 900px">
        @include('minha-area._topo', ['titulo' => 'Marcar atendimento'])
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ route('minha-area.atendimento.pedir') }}" class="card shadow-sm mb-4">@csrf
            <div class="card-body row g-3">
                <div class="col-md-6"><label class="form-label">Com quem você quer falar?</label>
                    <select name="area" class="form-select" required>@foreach (\App\Models\AtendimentoPedido::AREAS as $k => $v)<option value="{{ $k }}" @selected(old('area') === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="col-md-6"><label class="form-label">Como prefere?</label>
                    <select name="modalidade" class="form-select"><option value="presencial">Na sede da ASPRA</option><option value="online">Por vídeo (online)</option><option value="telefone">Por telefone</option></select></div>
                <div class="col-12"><label class="form-label">Conte o assunto em poucas palavras</label><textarea name="assunto" rows="3" class="form-control" required maxlength="1000">{{ old('assunto') }}</textarea></div>
                <div class="col-md-6"><label class="form-label">Melhores dias e horários (opcional)</label><input name="preferencia" class="form-control" maxlength="300" placeholder="Ex.: terças à tarde" value="{{ old('preferencia') }}"></div>
                <div class="col-md-6"><label class="form-label">Telefone para contato</label><input name="telefone" class="form-control" maxlength="30" value="{{ old('telefone', $telefone) }}"></div>
                <div class="col-12"><label class="form-label">É para um dependente? (opcional)</label><input name="para" class="form-control" maxlength="120" placeholder="Nome e parentesco. Deixe em branco se for para você." value="{{ old('para') }}"></div>
            </div>
            <div class="card-footer text-end"><button class="btn btn-primary">Pedir atendimento</button></div>
        </form>
        <h5>Meus pedidos</h5>
        <ul class="list-group shadow-sm">
            @forelse ($pedidos as $p)
                <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                    <div><div class="fw-semibold">{{ \App\Models\AtendimentoPedido::AREAS[$p->area] ?? $p->area }}</div><div class="small text-muted">{{ \Illuminate\Support\Str::limit($p->assunto, 90) }} · pedido em {{ $p->created_at->format('d/m/Y') }}</div>
                        @if ($p->atendimento)<div class="small text-success"><i class="bi bi-calendar-check"></i> {{ $p->atendimento->data_hora->format('d/m/Y \à\s H:i') }}{{ $p->atendimento->advogado ? ' com ' . $p->atendimento->advogado->nome : '' }}</div>@endif
                        @if ($p->resposta && !$p->atendimento)<div class="small">{{ $p->resposta }}</div>@endif</div>
                    <div class="text-end"><span class="badge bg-{{ ['pendente' => 'warning text-dark', 'agendado' => 'success', 'cancelado' => 'secondary'][$p->status] }}">{{ \App\Models\AtendimentoPedido::STATUS[$p->status] }}</span>
                        @if ($p->status === 'pendente')<form method="POST" action="{{ route('minha-area.atendimento.cancelar', $p) }}" class="d-inline">@csrf<button class="btn btn-link btn-sm text-danger p-0 ms-1">cancelar</button></form>@endif</div>
                </li>
            @empty<li class="list-group-item text-muted small">Nenhum pedido ainda.</li>@endforelse
        </ul>
    </div>
@endsection
