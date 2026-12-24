@extends('layouts.main')

@section('title', 'ASPRA-RN - Atendimento WhatsApp')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h3 class="mb-0"><i class="bi bi-whatsapp text-success me-1"></i> Atendimento WhatsApp</h3>
            @if ($gestor)
                <a href="{{ route('atendimento.config') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-gear me-1"></i> Números e setores</a>
            @endif
        </div>

        @if (session('success'))<div class="alert alert-success py-2">{{ session('success') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger py-2">{{ session('error') }}</div>@endif

        <ul class="nav nav-tabs mb-3">
            @foreach (['fila' => 'Na fila', 'meus' => 'Meus atendimentos', 'andamento' => 'Em andamento no setor', 'encerrados' => 'Encerrados'] + ($gestor ? ['robo' => 'Escolhendo o setor'] : []) as $k => $nome)
                <li class="nav-item">
                    <a class="nav-link {{ $aba === $k ? 'active' : '' }}" style="color: var(--bs-body-color)" href="{{ route('atendimento.index', ['aba' => $k, 'setor' => request('setor')]) }}">
                        {{ $nome }} @if (isset($contagem[$k]) && $contagem[$k] > 0)<span class="badge bg-{{ $k === 'fila' ? 'warning text-dark' : 'secondary' }}">{{ $contagem[$k] }}</span>@endif
                    </a>
                </li>
            @endforeach
        </ul>

        @if ($filas->count() > 1)
            <div class="d-flex flex-wrap gap-1 mb-3">
                <a href="{{ route('atendimento.index', ['aba' => $aba]) }}" class="btn btn-sm {{ request('setor') ? 'btn-outline-secondary' : 'btn-secondary' }}">Todos os meus setores</a>
                @foreach ($filas as $f)
                    <a href="{{ route('atendimento.index', ['aba' => $aba, 'setor' => $f->id]) }}" class="btn btn-sm {{ (int) request('setor') === $f->id ? 'btn-secondary' : 'btn-outline-secondary' }}">{{ $f->nome }}</a>
                @endforeach
            </div>
        @elseif ($filas->isEmpty())
            <div class="alert alert-warning">Você ainda não está em nenhum setor de atendimento. Peça ao presidente ou ao administrador para incluir você.</div>
        @endif

        <div class="list-group shadow-sm">
            @forelse ($conversas as $c)
                @php $novas = $c->naoLidas(); @endphp
                <a href="{{ route('atendimento.show', $c) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2">
                    <div>
                        <div class="fw-semibold">{{ $c->associado?->nome ?? $c->nome_contato ?? $c->telefoneFormatado() }}
                            @if (!$c->associado)<span class="badge bg-light text-dark border">não identificado</span>@endif</div>
                        <div class="small text-muted">{{ $c->numero }} · {{ $c->telefoneFormatado() }} · número {{ $c->canal->nome }}{{ $c->fila ? ' · ' . $c->fila->nome : '' }}{{ $c->atendente ? ' · com ' . $c->atendente->name : '' }}</div>
                    </div>
                    <div class="text-end">
                        <div class="small text-muted">{{ $c->ultima_mensagem_em?->locale('pt_BR')->diffForHumans() }}</div>
                        @if ($novas > 0)<span class="badge bg-success">{{ $novas }} nova(s)</span>@endif
                    </div>
                </a>
            @empty
                <div class="list-group-item text-center text-muted py-4">Nenhum atendimento aqui.</div>
            @endforelse
        </div>
        <div class="mt-3">{{ $conversas->links('pagination::bootstrap-5') }}</div>
    </div>
    <script>setTimeout(() => location.reload(), 30000);</script>
@endsection
