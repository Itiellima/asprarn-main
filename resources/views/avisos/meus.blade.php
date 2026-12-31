@extends('layouts.main')

@section('title', 'ASPRA-RN - Meus avisos')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4" style="max-width: 900px">
        @include('minha-area._topo', ['titulo' => 'Meus avisos'])
        <h5>Últimos avisos</h5>
        <div class="list-group shadow-sm mb-4">
            @forelse ($recentes as $n)
                <div @class(['list-group-item', 'list-group-item-warning' => in_array($n->id, $novos)])>
                    <div class="d-flex justify-content-between gap-2"><b>{{ $n->titulo }} @if (in_array($n->id, $novos))<span class="badge text-bg-warning">novo</span>@endif</b><span class="small text-muted">{{ $n->created_at?->format('d/m/Y H:i') }}</span></div>
                    <div class="small" style="white-space: pre-line">{{ $n->mensagem }}</div>
                    @if (\Illuminate\Support\Str::startsWith((string) $n->link, ['https://', 'http://']))<a href="{{ $n->link }}" class="btn btn-sm btn-primary my-1"><i class="bi bi-box-arrow-up-right"></i> Abrir</a>@endif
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
        <h5>Por onde quer receber</h5>
        <p class="text-muted">Escolha por onde quer receber as notificações, informações e divulgações da ASPRA. Para mudar o telefone ou o e-mail, atualize seu cadastro.</p>
        <form method="POST" action="{{ route('minha-area.avisos.salvar') }}" class="card shadow-sm mb-4">@csrf @method('PUT')
            <div class="card-body">@include('avisos._chaves', ['aparelhos' => $aparelhos])</div>
            <div class="card-footer text-end"><button class="btn btn-primary">Salvar</button></div>
        </form>
        @include('app._notificacoes_celular')
    </div>
@endsection
