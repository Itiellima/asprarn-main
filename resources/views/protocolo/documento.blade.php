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
                            <div class="texto-documento" style="text-align: justify">{!! $doc->conteudoHtml() !!}</div>
                            <style>.texto-documento p{margin-bottom:.6rem;text-indent:1.5cm}.texto-documento table{border-collapse:collapse;width:100%}.texto-documento td,.texto-documento th{border:1px solid #999;padding:4px 6px}.texto-documento blockquote{margin-left:4cm;font-size:.92em}</style>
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

                {{-- Pedidos de assinatura (o documento entra na lista "Para assinar" da pessoa) --}}
                @if (!$doc->externo() && !$doc->cancelado())
                    @php $pedidos = $doc->pedidosAssinatura()->with('usuario:id,name', 'solicitante:id,name')->get(); @endphp
                    <div class="card shadow-sm mb-3">
                        <div class="card-header"><strong>Pedidos de assinatura</strong></div>
                        <ul class="list-group list-group-flush small">
                            @forelse ($pedidos as $pd)
                                <li class="list-group-item d-flex justify-content-between gap-2">
                                    <span>{{ $pd->usuario?->name }}@if ($pd->cargo), {{ $pd->cargo }}@endif
                                        <span class="d-block text-muted">pedido por {{ $pd->solicitante?->name }} em {{ $pd->created_at->format('d/m H:i') }}</span></span>
                                    @if ($pd->atendido_em)
                                        <span class="badge bg-success align-self-start">assinou</span>
                                    @elseif ($pd->cancelado_em)
                                        <span class="badge bg-secondary align-self-start">cancelado</span>
                                    @else
                                        <form method="POST" action="{{ route('protocolo.pedidos.cancelar', $pd) }}">@csrf<button class="btn btn-link btn-sm p-0 text-danger">cancelar</button></form>
                                    @endif
                                </li>
                            @empty
                                <li class="list-group-item text-muted">Nenhum pedido.</li>
                            @endforelse
                        </ul>
                        @if ($p->emTramitacao())
                            <div class="card-body border-top">
                                <form method="POST" action="{{ route('protocolo.documentos.pedirAssinatura', $doc) }}">
                                    @csrf
                                    <select name="user_id" class="form-select form-select-sm mb-2" required>
                                        <option value="">Pedir a assinatura de…</option>
                                        @foreach ($equipe as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
                                    </select>
                                    <input name="cargo" class="form-control form-control-sm mb-2" placeholder="Cargo de quem assina (opcional)">
                                    <input name="mensagem" class="form-control form-control-sm mb-2" maxlength="500" placeholder="Recado (opcional)">
                                    <button class="btn btn-outline-primary btn-sm w-100"><i class="bi bi-send me-1"></i> Pedir assinatura</button>
                                </form>
                            </div>
                        @endif
                    </div>
                @endif

                {{-- Ciência no documento --}}
                <div class="card shadow-sm mb-3">
                    <div class="card-header d-flex justify-content-between align-items-center"><strong>Ciência</strong>
                        @unless ($jaDeuCiencia)
                            <form method="POST" action="{{ route('protocolo.ciencia', $p) }}">@csrf<input type="hidden" name="documento_id" value="{{ $doc->id }}">
                                <button class="btn btn-sm btn-outline-success"><i class="bi bi-check2-circle me-1"></i> Dar ciência</button></form>
                        @endunless
                    </div>
                    <ul class="list-group list-group-flush small">
                        @forelse ($doc->ciencias()->with('usuario:id,name', 'unidade:id,sigla')->get() as $c)
                            <li class="list-group-item">{{ $c->usuario?->name }}@if ($c->unidade) ({{ $c->unidade->sigla }})@endif <span class="text-muted">· {{ $c->created_at->format('d/m/Y H:i') }}</span></li>
                        @empty
                            <li class="list-group-item text-muted">Ninguém deu ciência ainda.</li>
                        @endforelse
                    </ul>
                </div>

                {{-- Publicação para os associados --}}
                @if (!$doc->externo() && !$doc->cancelado())
                    @php $pubs = $doc->publicacoes; @endphp
                    @if ($pubs->isNotEmpty() || ($podePublicar && !$doc->rascunho() && $p->nivel_acesso !== 'sigiloso'))
                        <div class="card shadow-sm mb-3 border-primary">
                            <div class="card-header bg-primary text-white"><strong><i class="bi bi-megaphone me-1"></i> Publicação para os associados</strong></div>
                            <ul class="list-group list-group-flush small">
                                @foreach ($pubs as $pub)
                                    <li class="list-group-item"><a href="{{ route('protocolo.publicacoes.show', $pub) }}">{{ $pub->publicado_em->format('d/m/Y H:i') }} – {{ $pub->alcanceDescricao() }}</a>
                                        @if ($pub->retirada_em)<span class="badge bg-secondary">retirada</span>@endif</li>
                                @endforeach
                            </ul>
                            @if ($podePublicar && !$doc->rascunho() && $p->nivel_acesso !== 'sigiloso')
                                <div class="card-body border-top">
                                    <form method="POST" action="{{ route('protocolo.documentos.publicar', $doc) }}"
                                        onsubmit="return confirm('Publicar este documento para os associados escolhidos? Eles passam a ver o texto na área do associado.')">
                                        @csrf
                                        <input name="titulo" class="form-control form-control-sm mb-2" maxlength="250" value="{{ $doc->especieDescricao() }} – {{ $doc->titulo }}" placeholder="Título da publicação">
                                        <select name="alcance" class="form-select form-select-sm mb-2" onchange="this.form.regional_id.hidden = this.value !== 'regional'">
                                            <option value="todos">Todos os associados ativos</option>
                                            <option value="regional">Só os associados de uma regional</option>
                                        </select>
                                        <select name="regional_id" class="form-select form-select-sm mb-2" hidden>
                                            @foreach ($regionais as $r)<option value="{{ $r->id }}">{{ $r->nome }}</option>@endforeach
                                        </select>
                                        <div class="form-check"><input type="hidden" name="exige_ciencia" value="0"><input class="form-check-input" type="checkbox" name="exige_ciencia" value="1" id="pubCiencia" checked>
                                            <label class="form-check-label" for="pubCiencia">Pedir que deem ciência</label></div>
                                        <div class="form-check"><input class="form-check-input" type="checkbox" name="canais[]" value="email" id="pubEmail" checked>
                                            <label class="form-check-label" for="pubEmail">Avisar por e-mail</label></div>
                                        <div class="form-check"><input class="form-check-input" type="checkbox" name="canais[]" value="whatsapp" id="pubWpp">
                                            <label class="form-check-label" for="pubWpp">Avisar por WhatsApp <small class="text-muted">(sai aos poucos)</small></label></div>
                                        <div class="form-check mb-2"><input type="hidden" name="no_site" value="0"><input class="form-check-input" type="checkbox" name="no_site" value="1" id="pubSite">
                                            <label class="form-check-label" for="pubSite">Publicar também no site</label></div>
                                        <button class="btn btn-primary btn-sm w-100"><i class="bi bi-megaphone me-1"></i> Publicar</button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    @endif
                @endif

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
