@extends('layouts.main')

@section('title', 'ASPRA-RN - Documento ' . $doc->numeroDocumento())

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <a href="{{ route('protocolo.show', $p) }}" class="small"><i class="bi bi-arrow-left"></i> Processo {{ $p->numero }}</a>

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mt-2 mb-3">
            <div>
                <h3 class="mb-1">{{ $doc->especieDescricao() }} – {{ $doc->titulo }}</h3>
                <div class="small text-muted">Documento nº {{ $doc->numeroDocumento() }} · {{ $doc->unidade?->sigla }} · {{ $doc->autor?->name }} · {{ $doc->created_at->format('d/m/Y H:i') }}
                    @if ($doc->visivel_interessado) · <i class="bi bi-eye"></i> o interessado vê @endif</div>
            </div>
            <span class="badge fs-6 bg-{{ $doc->statusCor() }}">{{ $doc->statusDescricao() }}</span>
        </div>

        @if ($doc->cancelado())
            <div class="alert alert-danger small">Cancelado em {{ $doc->cancelado_em->format('d/m/Y H:i') }}. Motivo: {{ $doc->cancelado_motivo }}</div>
        @endif

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card shadow-sm">
                    <div class="card-body">
                        @if ($doc->externo())
                            <p class="mb-2"><i class="bi bi-paperclip"></i> {{ $doc->arquivo_nome }}</p>
                            <a href="{{ route('protocolo.documentos.arquivo', $doc) }}" target="_blank" class="btn btn-outline-primary btn-sm">Abrir arquivo</a>
                            <div class="small text-muted mt-2 text-break">SHA-256 {{ $doc->hash }}</div>
                            @if (str_contains((string) $doc->arquivo_mime, 'pdf') && \App\Services\Assinaturas\AssinaturaService::podeGerenciar(auth()->user()))
                                <div class="small mt-3">Precisa colher assinaturas digitais neste PDF? Use <a href="{{ route('assinaturas.create') }}">Assinaturas de documentos</a> (RUK ou gov.br) e junte o PDF assinado de volta ao processo.</div>
                            @endif
                        @else
                            <div style="white-space: pre-wrap">{{ $doc->conteudo }}</div>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card shadow-sm mb-3">
                    <div class="card-header"><strong>Assinaturas</strong></div>
                    <ul class="list-group list-group-flush small">
                        @forelse ($doc->assinaturas as $a)
                            <li class="list-group-item"><strong>{{ $a->nome }}</strong>@if ($a->cargo), {{ $a->cargo }}@endif
                                <div class="text-muted">{{ $a->assinado_em->format('d/m/Y H:i') }} · código {{ $a->codigo }}</div></li>
                        @empty
                            <li class="list-group-item text-muted">{{ $doc->externo() ? 'Documento externo: juntado, sem assinatura no sistema.' : 'Ninguém assinou ainda.' }}</li>
                        @endforelse
                    </ul>
                    @if (!$doc->externo() && !$doc->cancelado() && !$jaAssinou && $p->emTramitacao())
                        <div class="card-body border-top">
                            <form action="{{ route('protocolo.documentos.assinar', $doc) }}" method="POST">
                                @csrf
                                <input name="cargo" class="form-control form-control-sm mb-2" placeholder="Seu cargo (ex.: Presidente Executivo)">
                                <input type="password" name="senha" class="form-control form-control-sm mb-2" placeholder="Sua senha" required autocomplete="current-password">
                                <button class="btn btn-success btn-sm w-100"><i class="bi bi-pen me-1"></i> Assinar</button>
                            </form>
                        </div>
                    @endif
                </div>

                <div class="d-grid gap-2">
                    @if (!$doc->externo())
                        <a href="{{ route('protocolo.documentos.imprimir', $doc) }}" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="bi bi-printer me-1"></i> Imprimir / PDF</a>
                    @endif
                    @if ($podeEditar)
                        <a href="{{ route('protocolo.documentos.edit', $doc) }}" class="btn btn-outline-primary btn-sm">Editar rascunho</a>
                        <form action="{{ route('protocolo.documentos.destroy', $doc) }}" method="POST" onsubmit="return confirm('Excluir este rascunho?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-outline-danger btn-sm w-100">Excluir rascunho</button>
                        </form>
                    @elseif (!$doc->cancelado() && !$doc->rascunho())
                        <details class="border rounded p-2 small">
                            <summary class="text-danger">Cancelar documento</summary>
                            <form action="{{ route('protocolo.documentos.cancelar', $doc) }}" method="POST" class="mt-2">
                                @csrf
                                <textarea name="motivo" rows="2" class="form-control form-control-sm mb-2" required placeholder="Motivo"></textarea>
                                <button class="btn btn-outline-danger btn-sm w-100">Cancelar (fica no processo, marcado)</button>
                            </form>
                        </details>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
