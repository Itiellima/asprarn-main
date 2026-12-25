@extends('layouts.main')

@section('title', 'ASPRA-RN - Publicação')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <a href="{{ route('protocolo.documentos.show', $pub->documento) }}" class="small"><i class="bi bi-arrow-left"></i> Documento {{ $pub->documento->numeroDocumento() }}</a>
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mt-2 mb-3">
            <div>
                <h3 class="mb-1"><i class="bi bi-megaphone"></i> {{ $pub->titulo }}</h3>
                <div class="small text-muted">Processo <a href="{{ route('protocolo.show', $pub->processo) }}">{{ $pub->processo->numero }}</a> · publicado por {{ $pub->autor?->name }}
                    em {{ $pub->publicado_em->format('d/m/Y H:i') }} · {{ $pub->alcanceDescricao() }}
                    · avisos: {{ collect($pub->canais)->map(fn ($c) => ['painel' => 'área do associado', 'email' => 'e-mail', 'whatsapp' => 'WhatsApp'][$c] ?? $c)->join(', ') }}
                    @if ($pub->no_site) · <a href="{{ route('comunicados.site.show', $pub) }}" target="_blank">no site</a>@endif</div>
            </div>
            @if ($pub->retirada_em)
                <span class="badge bg-secondary fs-6">Retirada em {{ $pub->retirada_em->format('d/m/Y') }}</span>
            @endif
        </div>

        <div class="row g-3 mb-3">
            @php $total = max(1, $pub->total_destinatarios); @endphp
            <div class="col-md-4"><div class="card shadow-sm"><div class="card-body"><div class="text-muted small">Associados</div><div class="fs-3">{{ $pub->total_destinatarios }}</div></div></div></div>
            <div class="col-md-4"><div class="card shadow-sm"><div class="card-body"><div class="text-muted small">Abriram</div>
                <div class="fs-3">{{ $contagem['viram'] }} <small class="fs-6 text-muted">({{ round($contagem['viram'] * 100 / $total) }}%)</small></div></div></div></div>
            <div class="col-md-4"><div class="card shadow-sm"><div class="card-body"><div class="text-muted small">Deram ciência</div>
                <div class="fs-3">{{ $contagem['cientes'] }} <small class="fs-6 text-muted">({{ round($contagem['cientes'] * 100 / $total) }}%)</small></div></div></div></div>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-2">
            @foreach (['todos' => 'Todos', 'cientes' => 'Deram ciência', 'pendentes' => 'Sem ciência', 'nao_viram' => 'Não abriram'] as $f => $rotulo)
                <a href="{{ route('protocolo.publicacoes.show', [$pub, 'filtro' => $f]) }}" class="btn btn-sm {{ $filtro === $f ? 'btn-primary' : 'btn-outline-primary' }}">{{ $rotulo }}</a>
            @endforeach
            <a href="{{ route('protocolo.publicacoes.show', [$pub, 'filtro' => $filtro, 'formato' => 'csv']) }}" class="btn btn-sm btn-outline-secondary ms-auto"><i class="bi bi-download"></i> Planilha (CSV)</a>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="table-responsive">
                <table class="table table-sm mb-0 small align-middle">
                    <thead class="table-light"><tr><th>Associado</th><th>Abriu</th><th>Ciência</th></tr></thead>
                    <tbody>
                        @forelse ($lista as $l)
                            <tr><td>{{ $l->associado?->nome }}</td><td>{{ $l->visualizado_em?->format('d/m/Y H:i') ?? '—' }}</td>
                                <td>@if ($l->ciente_em)<span class="text-success"><i class="bi bi-check2-circle"></i> {{ $l->ciente_em->format('d/m/Y H:i') }}</span>@else — @endif</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-3">Ninguém nesta lista.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        {{ $lista->links('pagination::bootstrap-5') }}

        @if ($podePublicar && !$pub->retirada_em)
            <details class="border rounded p-2 small mt-3" style="max-width: 560px">
                <summary class="text-danger">Retirar a publicação</summary>
                <form method="POST" action="{{ route('protocolo.publicacoes.retirar', $pub) }}" class="mt-2">@csrf
                    <textarea name="motivo" rows="2" class="form-control form-control-sm mb-2" required minlength="5" placeholder="Motivo"></textarea>
                    <button class="btn btn-outline-danger btn-sm">Retirar (os associados deixam de ver; o registro de ciência fica guardado)</button>
                </form>
            </details>
        @endif
    </div>
@endsection
