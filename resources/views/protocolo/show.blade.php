@extends('layouts.main')

@section('title', 'ASPRA-RN - Processo ' . $p->numero)

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <style>
        details.acao { border: 1px solid #dee2e6; border-radius: .375rem; padding: .5rem .75rem; margin-bottom: .5rem; }
        details.acao summary { cursor: pointer; font-weight: 600; }
        details.acao[open] summary { margin-bottom: .5rem; }
    </style>

    <div class="container py-4">
        <a href="{{ route('protocolo.index') }}" class="small"><i class="bi bi-arrow-left"></i> Caixa do setor</a>

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mt-2 mb-2">
            <div>
                <h3 class="mb-1">Processo {{ $p->numero }}</h3>
                <div class="text-muted">{{ $p->tipo->nome }} · {{ $p->assunto }}</div>
            </div>
            <div class="text-end">
                <span class="badge fs-6 bg-{{ $p->statusCor() }}">{{ $p->statusDescricao() }}</span>
                <div class="small mt-1">
                    <i class="bi {{ $p->nivel_acesso === 'sigiloso' ? 'bi-lock-fill text-danger' : ($p->nivel_acesso === 'restrito' ? 'bi-lock' : 'bi-unlock') }}"></i>
                    {{ $p->nivelDescricao() }}
                </div>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-body small row g-2">
                <div class="col-md-4"><span class="text-muted">Interessado:</span> {{ $p->nomeInteressado() ?? '—' }}
                    @if ($p->interessado) <span class="badge bg-light text-dark border">associado</span> @endif</div>
                <div class="col-md-4"><span class="text-muted">Aberto por:</span> {{ $p->autor?->name }} ({{ $p->unidadeGeradora->sigla }}) em {{ $p->created_at->format('d/m/Y H:i') }}
                    @if ($p->aberto_pelo_associado) <span class="badge bg-info">pela área do associado</span> @endif</div>
                <div class="col-md-4"><span class="text-muted">Aberto agora em:</span>
                    @forelse ($p->abertoEm as $u)
                        <span class="badge bg-light text-dark border" title="{{ $u->nome }}">{{ $u->sigla }}@if ($u->pivot->prazo) · prazo {{ \Carbon\Carbon::parse($u->pivot->prazo)->format('d/m') }}@endif @if (!$u->pivot->recebido_em) · não recebido @endif</span>
                    @empty — @endforelse
                </div>
                @if ($p->especificacao)<div class="col-12"><span class="text-muted">Especificação:</span> {{ $p->especificacao }}</div>@endif
                @if ($p->status === 'sobrestado')<div class="col-12 text-warning">Sobrestado: {{ $p->motivo_sobrestamento }}</div>@endif
                @if ($p->aguardando_interessado)<div class="col-12 text-warning">Aguardando resposta do interessado até {{ $p->prazo_interessado?->format('d/m/Y') }}.</div>@endif
            </div>
        </div>

        @if ($abertoAqui && !$pivotAqui->recebido_em)
            <form action="{{ route('protocolo.receber', $p) }}" method="POST" class="alert alert-primary d-flex justify-content-between align-items-center">
                @csrf
                <span>Este processo chegou ao setor <strong>{{ $unidade->sigla }}</strong> e ainda não foi recebido.</span>
                <button class="btn btn-primary btn-sm">Receber</button>
            </form>
        @endif

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card shadow-sm mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <strong>Documentos</strong>
                        @if ($abertoAqui && $p->emTramitacao())
                            <div class="dropdown">
                                <button class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-file-earmark-plus"></i> Incluir documento</button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    @foreach (\App\Models\ProtocoloDocumento::ESPECIES_INTERNAS as $chave => $rotulo)
                                        <li><a class="dropdown-item" href="{{ route('protocolo.documentos.create', [$p, 'especie' => $chave]) }}">{{ $rotulo }}</a></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div>
                    <ul class="list-group list-group-flush small">
                        @forelse ($p->documentos as $d)
                            <li class="list-group-item d-flex justify-content-between align-items-start {{ $d->cancelado() ? 'text-decoration-line-through text-muted' : '' }}">
                                <div>
                                    <span class="text-muted">{{ $d->ordem }}.</span>
                                    <a href="{{ route('protocolo.documentos.show', $d) }}">{{ $d->especieDescricao() }} – {{ $d->titulo }}</a>
                                    <div class="text-muted">
                                        nº {{ $d->numeroDocumento() }} · {{ $d->unidade?->sigla ?? ($d->enviado_pelo_interessado ? 'interessado' : '') }}
                                        · {{ $d->autor?->name }} · {{ $d->created_at->format('d/m/Y') }}
                                        @if ($d->assinaturas->isNotEmpty()) · {{ $d->assinaturas->count() }} assinatura(s) @endif
                                    </div>
                                </div>
                                <div class="text-nowrap">
                                    @if ($d->visivel_interessado)<i class="bi bi-eye text-info" title="O interessado vê este documento"></i>@endif
                                    @if ($d->externo())<i class="bi bi-paperclip" title="Documento externo"></i>@endif
                                    <span class="badge bg-{{ $d->statusCor() }}">{{ $d->statusDescricao() }}</span>
                                </div>
                            </li>
                        @empty
                            <li class="list-group-item text-muted">Nenhum documento ainda.</li>
                        @endforelse
                    </ul>
                    @if ($abertoAqui && $p->emTramitacao())
                        <div class="card-body border-top">
                            <details class="acao mb-0">
                                <summary><i class="bi bi-paperclip"></i> Juntar documento externo (PDF ou imagem)</summary>
                                <form action="{{ route('protocolo.documentos.juntar', $p) }}" method="POST" enctype="multipart/form-data" class="row g-2 small">
                                    @csrf
                                    <div class="col-md-6"><input name="titulo" class="form-control form-control-sm" placeholder="Nome do documento (ex.: Ofício nº 12/2026 da PM)" required></div>
                                    <div class="col-md-6"><input type="file" name="arquivo" accept="application/pdf,image/jpeg,image/png" class="form-control form-control-sm" required><div class="form-text">PDF, JPG ou PNG, até 10 MB.</div></div>
                                    <div class="col-md-8"><label><input type="checkbox" name="visivel_interessado" value="1"> O interessado pode ver</label></div>
                                    <div class="col-md-4 text-end"><button class="btn btn-sm btn-outline-primary">Juntar</button></div>
                                </form>
                            </details>
                        </div>
                    @endif
                </div>
            </div>

            <div class="col-lg-5">
                @if ($abertoAqui && $p->emTramitacao())
                    <div class="card shadow-sm mb-4">
                        <div class="card-header"><strong>Ações do setor {{ $unidade->sigla }}</strong></div>
                        <div class="card-body small">
                            @if ($p->status === 'aberto')
                                <details class="acao" open>
                                    <summary><i class="bi bi-send"></i> Enviar processo</summary>
                                    <form action="{{ route('protocolo.enviar', $p) }}" method="POST">
                                        @csrf
                                        <div class="border rounded p-2 mb-2" style="max-height: 160px; overflow:auto">
                                            @foreach ($destinos as $d)
                                                <div class="form-check"><input class="form-check-input" type="checkbox" name="destinos[]" value="{{ $d->id }}" id="dest{{ $d->id }}">
                                                    <label class="form-check-label" for="dest{{ $d->id }}">{{ $d->rotulo() }}</label></div>
                                            @endforeach
                                        </div>
                                        <textarea name="despacho" rows="2" class="form-control form-control-sm mb-2" placeholder="Despacho / orientação (opcional)"></textarea>
                                        <div class="d-flex gap-2 align-items-center mb-2">
                                            <label class="text-nowrap">Prazo (dias)</label>
                                            <input type="number" name="prazo_dias" min="1" max="365" class="form-control form-control-sm" style="max-width: 90px">
                                        </div>
                                        <label class="d-block"><input type="checkbox" name="manter_aberto" value="1"> Manter aberto também no meu setor</label>
                                        <label class="d-block mb-2"><input type="checkbox" name="visivel_interessado" value="1"> Mostrar este andamento ao interessado</label>
                                        <button class="btn btn-primary btn-sm w-100">Enviar</button>
                                    </form>
                                </details>
                                <details class="acao">
                                    <summary><i class="bi bi-check2-square"></i> Concluir no setor</summary>
                                    <form action="{{ route('protocolo.concluir', $p) }}" method="POST" onsubmit="return confirm('Concluir o processo no setor {{ $unidade->sigla }}?')">
                                        @csrf
                                        <textarea name="observacao" rows="2" class="form-control form-control-sm mb-2" placeholder="Observação (opcional)"></textarea>
                                        <label class="d-block mb-2"><input type="checkbox" name="visivel_interessado" value="1"> Mostrar ao interessado</label>
                                        <button class="btn btn-success btn-sm w-100">Concluir</button>
                                        <div class="text-muted mt-1">Se este for o último setor com o processo aberto, o processo fica concluído.</div>
                                    </form>
                                </details>
                                @if ($p->interessado_associado_id)
                                    <details class="acao">
                                        <summary><i class="bi bi-person-exclamation"></i> Pedir algo ao interessado</summary>
                                        <form action="{{ route('protocolo.diligencia', $p) }}" method="POST">
                                            @csrf
                                            <textarea name="pedido" rows="2" class="form-control form-control-sm mb-2" required placeholder="Ex.: envie cópia do contracheque de novembro"></textarea>
                                            <div class="d-flex gap-2 align-items-center mb-2"><label class="text-nowrap">Prazo (dias)</label>
                                                <input type="number" name="prazo_dias" value="10" min="1" max="90" class="form-control form-control-sm" style="max-width: 90px"></div>
                                            <button class="btn btn-outline-warning btn-sm w-100">Enviar pedido ao interessado</button>
                                        </form>
                                    </details>
                                @endif
                                <details class="acao">
                                    <summary><i class="bi bi-pause-circle"></i> Sobrestar (suspender)</summary>
                                    <form action="{{ route('protocolo.sobrestar', $p) }}" method="POST">
                                        @csrf
                                        <textarea name="motivo" rows="2" class="form-control form-control-sm mb-2" required placeholder="Motivo"></textarea>
                                        <button class="btn btn-outline-secondary btn-sm w-100">Sobrestar</button>
                                    </form>
                                </details>
                            @else
                                <form action="{{ route('protocolo.retomar', $p) }}" method="POST" class="mb-2">@csrf<button class="btn btn-outline-primary btn-sm w-100">Retomar o processo</button></form>
                            @endif
                            <details class="acao">
                                <summary><i class="bi bi-shield-lock"></i> Nível de acesso</summary>
                                <form action="{{ route('protocolo.nivel', $p) }}" method="POST" class="d-flex gap-2">
                                    @csrf
                                    <select name="nivel_acesso" class="form-select form-select-sm">
                                        @foreach (\App\Models\ProtocoloProcesso::NIVEIS as $chave => [$rotulo, $explica])
                                            <option value="{{ $chave }}" @selected($p->nivel_acesso === $chave)>{{ $rotulo }}</option>
                                        @endforeach
                                    </select>
                                    <button class="btn btn-outline-secondary btn-sm">Salvar</button>
                                </form>
                            </details>
                            @if ($p->nivel_acesso === 'sigiloso')
                                <details class="acao">
                                    <summary><i class="bi bi-key"></i> Credenciais ({{ $p->credenciados->count() }})</summary>
                                    <div class="text-muted mb-2">{{ $p->credenciados->pluck('name')->join(', ') }}</div>
                                    <form action="{{ route('protocolo.credenciar', $p) }}" method="POST" class="d-flex gap-2">
                                        @csrf
                                        <select name="user_id" class="form-select form-select-sm">
                                            @foreach ($usuarios as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
                                        </select>
                                        <button class="btn btn-outline-secondary btn-sm text-nowrap">Dar acesso</button>
                                    </form>
                                </details>
                            @endif
                        </div>
                    </div>
                @elseif ($podeReabrir)
                    <div class="card shadow-sm mb-4">
                        <div class="card-body small">
                            <p class="mb-2">O processo não está aberto no seu setor ({{ $unidade->sigla }}), mas já passou por ele.</p>
                            <form action="{{ route('protocolo.reabrir', $p) }}" method="POST">
                                @csrf
                                <textarea name="motivo" rows="2" class="form-control form-control-sm mb-2" required placeholder="Motivo da reabertura"></textarea>
                                <button class="btn btn-outline-primary btn-sm w-100">Reabrir no meu setor</button>
                            </form>
                        </div>
                    </div>
                @else
                    <div class="alert alert-light border small">Você está consultando. Para agir, o processo precisa estar aberto no seu setor.</div>
                @endif
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header"><strong>Andamento</strong> <small class="text-muted">(<i class="bi bi-eye"></i> = o interessado vê)</small></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 small align-middle">
                    <thead class="table-light"><tr><th style="width: 130px">Data</th><th style="width: 90px">Setor</th><th style="width: 170px">Usuário</th><th>Descrição</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($p->andamentos as $a)
                            <tr>
                                <td class="text-nowrap">{{ $a->created_at->format('d/m/Y H:i') }}</td>
                                <td>{{ $a->unidade?->sigla ?? '—' }}</td>
                                <td>{{ $a->user_nome }}</td>
                                <td>{{ $a->descricao }}</td>
                                <td>@if ($a->visivel_interessado)<i class="bi bi-eye text-info"></i>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
