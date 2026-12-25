@extends('layouts.main')

@section('title', 'ASPRA-RN - Meus avisos')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4" style="max-width: 900px">
        @include('minha-area._topo', ['titulo' => 'Meus avisos'])
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        <p class="text-muted">Escolha por onde quer receber as notificações, informações e divulgações da ASPRA. Para mudar o telefone ou o e-mail, atualize seu cadastro.</p>
        <form method="POST" action="{{ route('minha-area.avisos.salvar') }}" class="card shadow-sm mb-4">@csrf @method('PUT')
            <div class="card-body">@include('avisos._chaves')</div>
            <div class="card-footer text-end"><button class="btn btn-primary">Salvar</button></div>
        </form>
        <h5>Últimos avisos</h5>
        <div class="list-group shadow-sm">
            @forelse ($recentes as $n)
                <div class="list-group-item">
                    <div class="d-flex justify-content-between"><b>{{ $n->titulo }}</b><span class="small text-muted">{{ $n->created_at?->format('d/m/Y H:i') }}</span></div>
                    <div class="small">{{ $n->mensagem }}</div>
                    <div class="small text-muted mt-1">
                        @if ($n->tipo === 'divulgacao')<span class="badge text-bg-info">Divulgação</span>@endif
                        <i class="bi bi-bell"></i> no sistema
                        @if ($n->whatsapp_em) · <i class="bi bi-whatsapp"></i> WhatsApp @endif
                        @if ($n->email_em) · <i class="bi bi-envelope"></i> e-mail @endif
                    </div>
                </div>
            @empty
                <div class="list-group-item text-muted">Nenhum aviso ainda.</div>
            @endforelse
        </div>
    </div>
@endsection
