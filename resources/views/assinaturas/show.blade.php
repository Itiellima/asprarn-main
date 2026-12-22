@extends('layouts.main')

@section('title', 'ASPRA-RN - ' . $doc->titulo)

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        @if ($gestor)
            <a href="{{ route('assinaturas.index') }}" class="small"><i class="bi bi-arrow-left"></i> Assinaturas</a>
        @else
            <a href="{{ route('assinaturas.minhas') }}" class="small"><i class="bi bi-arrow-left"></i> Minhas assinaturas</a>
        @endif

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mt-2 mb-3">
            <div>
                <h3 class="mb-1">{{ $doc->titulo }}</h3>
                <div class="small text-muted">
                    {{ $doc->provedor === 'ruk' ? 'Assinatura pela RUK' : 'Assinatura pelo gov.br' }}
                    · criado por {{ $doc->criador?->name }} em {{ $doc->created_at->format('d/m/Y H:i') }}
                    @if ($doc->origem instanceof \App\Models\PrestacaoContas)
                        · <a href="{{ route('prestacoes.show', $doc->origem) }}">prestação de {{ $doc->origem->competenciaDescricao() }}</a>
                    @endif
                </div>
                @if ($doc->descricao)<div class="small mt-1">{{ $doc->descricao }}</div>@endif
            </div>
            <span class="badge fs-6 bg-{{ $doc->statusCor() }}">{{ $doc->statusDescricao() }}</span>
        </div>

        @if ($doc->erro)
            <div class="alert alert-danger small">{{ $doc->erro }}</div>
        @endif

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card shadow-sm mb-4">
                    <div class="card-header"><strong>Signatários</strong> @if ($doc->seguir_ordem)<small class="text-muted">(na ordem)</small>@endif</div>
                    <ul class="list-group list-group-flush small">
                        @foreach ($doc->signatarios as $s)
                            <li class="list-group-item">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <strong>{{ $s->ordem }}. {{ $s->nome }}</strong> <span class="text-muted">· {{ $s->papelDescricao() }}</span>
                                        <div class="text-muted">{{ $s->email }} @if ($s->telefone) · {{ $s->telefone }} @endif
                                            @if ($s->whatsapp) · WhatsApp @endif @if ($s->usar_certificado) · com certificado @endif</div>
                                    </div>
                                    <div class="text-end">
                                        @if ($s->assinado_em)
                                            <span class="text-success"><i class="bi bi-check-circle"></i> {{ $s->assinado_em->format('d/m/Y H:i') }}</span>
                                        @elseif ($doc->pendente())
                                            <span class="text-warning"><i class="bi bi-hourglass-split"></i> pendente</span>
                                        @endif
                                    </div>
                                </div>

                                {{-- gov.br: a vez deste signatário --}}
                                @if ($doc->provedor === 'govbr' && $doc->pendente() && !$s->assinado_em
                                    && (!$doc->seguir_ordem || $proximo?->id === $s->id)
                                    && ($s->user_id === auth()->id() || $gestor))
                                    <div class="border rounded bg-light p-2 mt-2">
                                        <ol class="mb-2 ps-3">
                                            <li><a href="{{ route('assinaturas.baixar', [$doc, 'atual']) }}">Baixe o PDF</a> (versão mais recente, com as assinaturas anteriores).</li>
                                            <li>Abra o <a href="https://assinador.iti.br" target="_blank" rel="noopener">assinador do gov.br</a>, entre com a sua conta gov.br (nível prata ou ouro) e assine o PDF.</li>
                                            <li>Envie aqui o PDF que o gov.br gerou:</li>
                                        </ol>
                                        <form action="{{ route('assinaturas.enviarGovbr', [$doc, $s]) }}" method="POST" enctype="multipart/form-data" class="d-flex gap-2">
                                            @csrf
                                            <input type="file" name="arquivo" accept="application/pdf" class="form-control form-control-sm" required>
                                            <button class="btn btn-success btn-sm text-nowrap">Enviar assinatura</button>
                                        </form>
                                        @if ($s->user_id !== auth()->id())
                                            <div class="text-muted mt-1">Você está enviando em nome de {{ $s->nome }}.</div>
                                        @endif
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card shadow-sm mb-4">
                    <div class="card-header"><strong>Arquivos</strong></div>
                    <div class="card-body small">
                        <div><a href="{{ route('assinaturas.baixar', [$doc, 'original']) }}"><i class="bi bi-file-earmark-pdf"></i> PDF original</a>
                            <div class="text-muted text-break">SHA-256 {{ $doc->hash_original }}</div></div>
                        @if ($doc->arquivo_assinado)
                            <div class="mt-2"><a href="{{ route('assinaturas.baixar', [$doc, 'assinado']) }}" class="fw-semibold"><i class="bi bi-patch-check"></i> PDF assinado</a>
                                <div class="text-muted text-break">SHA-256 {{ $doc->hash_assinado }}</div></div>
                        @endif
                        @if ($doc->arquivo_auditoria)
                            <div class="mt-2"><a href="{{ route('assinaturas.baixar', [$doc, 'auditoria']) }}"><i class="bi bi-journal-check"></i> PDF assinado com o relatório de auditoria da RUK</a></div>
                        @endif
                        @if ($doc->concluido() && $doc->provedor === 'govbr')
                            <div class="mt-2 text-muted">Para conferir as assinaturas gov.br, envie o PDF assinado em <a href="https://validar.iti.gov.br" target="_blank" rel="noopener">validar.iti.gov.br</a>.</div>
                        @endif
                    </div>
                </div>

                @if ($gestor)
                    <div class="card shadow-sm mb-4">
                        <div class="card-header"><strong>Ações</strong></div>
                        <div class="card-body small d-grid gap-2">
                            @if (in_array($doc->status, ['rascunho', 'erro'], true))
                                <form action="{{ route('assinaturas.enviar', $doc) }}" method="POST"
                                    onsubmit="return confirm('Enviar para assinatura? {{ $doc->provedor === 'ruk' ? 'A RUK enviará o pedido a ' . $doc->signatarios->count() . ' pessoa(s).' : 'O primeiro signatário poderá assinar.' }}')">
                                    @csrf
                                    <button class="btn btn-success w-100"><i class="bi bi-send me-1"></i> Enviar para assinatura</button>
                                </form>
                                @if (!$doc->ruk_document_id && !$doc->enviado_em)
                                    <form action="{{ route('assinaturas.destroy', $doc) }}" method="POST"
                                        onsubmit="return confirm('Excluir este rascunho e o PDF anexado? Para corrigir, crie o documento de novo.')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-outline-danger w-100"><i class="bi bi-trash me-1"></i> Excluir rascunho</button>
                                    </form>
                                @endif
                            @endif
                            @if ($doc->provedor === 'ruk' && $doc->pendente())
                                <form action="{{ route('assinaturas.atualizar', $doc) }}" method="POST">
                                    @csrf
                                    <button class="btn btn-outline-primary w-100"><i class="bi bi-arrow-repeat me-1"></i> Atualizar agora</button>
                                </form>
                                <form action="{{ route('assinaturas.lembrete', $doc) }}" method="POST">
                                    @csrf
                                    <button class="btn btn-outline-secondary w-100"><i class="bi bi-bell me-1"></i> Reenviar lembrete</button>
                                </form>
                                <div class="text-muted">
                                    Documento na RUK: {{ $doc->ruk_document_id }}@if ($doc->ruk_etapa) · etapa {{ $doc->ruk_etapa }}@endif.
                                    Última consulta: {{ $doc->ultima_consulta_em?->format('d/m/Y H:i') ?? 'ainda não' }}.
                                </div>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
