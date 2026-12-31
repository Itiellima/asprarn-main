@extends('layouts.main')

@section('title', 'ASPRA-RN - Videoatendimento')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4">
        <h3><i class="bi bi-camera-video"></i> Videoatendimento</h3>
        <div class="row g-3 mb-3">
            @foreach ($areas as $a)
                <div class="col-md-{{ 12 / max(1, count($areas)) >= 4 ? (int) (12 / count($areas)) : 4 }}">
                    <div class="card shadow-sm h-100">
                        <div class="card-header d-flex justify-content-between" style="background:#0a499c;color:#fff"><b>Sala de espera – {{ \App\Models\Video\Sala::AREAS[$a] }}</b><span class="badge bg-light text-dark" data-qtd="{{ $a }}">{{ $filas[$a]->count() }}</span></div>
                        <ul class="list-group list-group-flush" data-fila="{{ $a }}">
                            @forelse ($filas[$a] as $i => $s)
                                <li class="list-group-item d-flex justify-content-between align-items-center"><div><b>{{ $i + 1 }}º</b> {{ $s->associado?->nome ?? $s->usuario?->name }}<div class="small text-muted">{{ $s->assunto }} · espera {{ $s->entrou_espera_em->diffForHumans(null, true) }}</div></div>
                                    <form method="POST" action="{{ route('video.atender', $s) }}">@csrf<button class="btn btn-sm btn-success"><i class="bi bi-camera-video"></i> Atender</button></form></li>
                            @empty
                                <li class="list-group-item text-muted small">Ninguém aguardando.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
            @endforeach
        </div>
        @include('app._notificacoes_celular', ['textoCelular' => 'Ative neste aparelho para receber as chamadas por vídeo dos associados'])
        <form method="POST" action="{{ route('video.convidar') }}" class="card shadow-sm mb-3">@csrf
            <div class="card-body row g-2 align-items-end">
                <div class="col-12"><b>Chamar um associado para o vídeo</b> <span class="small text-muted">(ex.: atendimento marcado na agenda; ele recebe o aviso com o link)</span></div>
                <div class="col-md-3"><input name="cpf" class="form-control form-control-sm" placeholder="CPF do associado" required value="{{ old('cpf') }}"></div>
                <div class="col-md-3"><select name="area" class="form-select form-select-sm">@foreach ($areas as $a)<option value="{{ $a }}">{{ \App\Models\Video\Sala::AREAS[$a] }}</option>@endforeach</select></div>
                <div class="col-md-4"><input name="assunto" class="form-control form-control-sm" maxlength="300" placeholder="Assunto"></div>
                <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Chamar</button></div>
            </div>
        </form>
        @if ($emAndamento->isNotEmpty())
            <h5>Em andamento</h5>
            <ul class="list-group shadow-sm mb-3">@foreach ($emAndamento as $s)<li class="list-group-item d-flex justify-content-between"><span>{{ $s->associado?->nome }} · {{ \App\Models\Video\Sala::AREAS[$s->area] }} · com {{ $s->atendente?->name }} {{ $s->status === 'chamando' ? '(aguardando o associado entrar)' : '' }}</span>@if ($s->atendente_id === auth()->id())<a href="{{ route('video.sala', $s) }}" class="btn btn-sm btn-primary">Voltar à sala</a>@endif</li>@endforeach</ul>
        @endif
        <h5>Últimos atendimentos</h5>
        @if ($usoGravacoes)
            <p class="small text-muted"><i class="bi bi-hdd"></i> Espaço das gravações: atendimentos {{ \App\Services\Whatsapp\ArquivoAtendimento::tamanho($usoGravacoes['atendimentos']) }} · reuniões {{ \App\Services\Whatsapp\ArquivoAtendimento::tamanho($usoGravacoes['reunioes']) }}. Não há prazo: elas ficam guardadas até alguém excluir.</p>
        @endif
        <table class="table table-sm bg-white shadow-sm">
            <thead><tr><th>Data</th><th>Associado</th><th>Setor</th><th>Atendente</th><th>Duração</th><th>Gravação</th></tr></thead>
            <tbody>@forelse ($recentes as $s)<tr><td>{{ $s->iniciada_em?->format('d/m/Y H:i') }}</td><td>{{ $s->associado?->nome }}</td><td>{{ \App\Models\Video\Sala::AREAS[$s->area] }}</td><td>{{ $s->atendente?->name }}</td><td>{{ $s->duracao() }}</td>
                <td>@if ($s->gravacoesSalvas())@include('video._gravacoes', ['rota' => 'video.gravacao', 'de' => $s, 'texto' => 'assistir', 'classe' => 'me-2'])@elseif ($s->gravacao === 'recusada')<span class="text-muted small">associado não autorizou</span>@else — @endif</td></tr>@empty<tr><td colspan="6" class="text-muted">Nenhum ainda.</td></tr>@endforelse</tbody>
        </table>
    </div>
    <script>
        // Atualiza as salas de espera a cada 8 s
        setInterval(async () => {
            try {
                const r = await fetch('{{ route('video.fila') }}', {headers: {Accept: 'application/json'}}); const d = await r.json();
                Object.entries(d).forEach(([a, lista]) => {
                    const el = document.querySelector('[data-qtd="' + a + '"]'); if (el && el.textContent != lista.length) location.reload();
                });
            } catch (e) {}
        }, 8000);
    </script>
@endsection
