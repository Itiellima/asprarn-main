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
                @if ($p->nivel_acesso !== 'sigiloso')
                    <div class="mt-2">@include('ia._botao', ['funcao' => 'resumir_processo', 'rotulo' => 'Resumir com IA', 'contextoTipo' => 'protocolo_processo', 'contextoId' => $p->id, 'pedeInstrucao' => true, 'placeholder' => 'Foco do resumo (opcional)'])</div>
                @endif
            </div>
            <div class="text-end">
                <div class="d-flex gap-1 justify-content-end mb-1">
                    @unless ($jaDeuCiencia)
                        <form method="POST" action="{{ route('protocolo.ciencia', $p) }}">@csrf
                            <button class="btn btn-sm btn-outline-success" title="Registra que você tomou conhecimento do processo"><i class="bi bi-check2-circle"></i> Dar ciência</button></form>
                    @endunless
                    <form method="POST" action="{{ route('protocolo.acompanhar', $p) }}">@csrf
                        <button class="btn btn-sm {{ $acompanha ? 'btn-warning' : 'btn-outline-warning' }}" title="Acompanhamento especial: o processo fica na sua lista, mesmo fora da caixa">
                            <i class="bi {{ $acompanha ? 'bi-star-fill' : 'bi-star' }}"></i> {{ $acompanha ? 'Acompanhando' : 'Acompanhar' }}</button></form>
                    <a href="#" class="btn btn-sm btn-outline-secondary" onclick="window.print(); return false;" title="Imprimir a página do processo"><i class="bi bi-printer"></i></a>
                </div>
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

        @if ($p->anexadoA)
            <div class="alert alert-dark small d-flex justify-content-between align-items-center gap-2">
                <span><i class="bi bi-link-45deg"></i> Este processo está <strong>anexado</strong> ao processo
                    <a href="{{ route('protocolo.show', $p->anexadoA) }}" class="alert-link">{{ $p->anexadoA->numero }}</a> e tramita dentro dele.</span>
                @hasanyrole('presidente|presidente_deliberativo')
                    <details class="small"><summary>Desanexar</summary>
                        <form method="POST" action="{{ route('protocolo.desanexar', $p) }}" class="mt-1 d-flex gap-1">@csrf
                            <input name="motivo" class="form-control form-control-sm" required minlength="5" placeholder="Motivo"><button class="btn btn-sm btn-outline-light">Desanexar</button></form>
                    </details>
                @endhasanyrole
            </div>
        @endif

        @if ($anotacao)
            <div class="alert {{ $anotacao->prioridade ? 'alert-danger' : 'alert-warning' }} small py-2"><i class="bi bi-sticky"></i>
                <strong>Anotação do setor {{ $unidade?->sigla }}:</strong> {{ $anotacao->texto }}
                <span class="text-muted">({{ $anotacao->autor?->name }}, {{ $anotacao->updated_at->format('d/m H:i') }})</span></div>
        @endif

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
                                <ul class="dropdown-menu dropdown-menu-end" style="max-height: 420px; overflow-y: auto">
                                    @foreach (\App\Models\ProtocoloTipoDocumento::internos() as $td)
                                        <li><a class="dropdown-item" href="{{ route('protocolo.documentos.create', [$p, 'especie' => $td->chave]) }}">{{ $td->nome }}
                                            @if ($td->publicavel)<i class="bi bi-megaphone text-muted small" title="Pode ser publicado para os associados"></i>@endif</a></li>
                                    @endforeach
                                    @hasanyrole('presidente|presidente_deliberativo|admin')
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item small text-muted" href="{{ route('protocolo.config') }}#tipos-documento"><i class="bi bi-gear"></i> Cadastrar outros tipos</a></li>
                                    @endhasanyrole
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
                                    <div class="col-md-4"><select name="tipo" class="form-select form-select-sm">
                                        @foreach (\App\Models\ProtocoloTipoDocumento::externos() as $te)<option value="{{ $te->chave }}">{{ $te->nome }}</option>@endforeach
                                    </select></div>
                                    <div class="col-md-8"><input name="titulo" class="form-control form-control-sm" placeholder="Nome do documento (ex.: Ofício nº 12/2026 da PM)" required></div>
                                    <div class="col-md-8"><input type="file" name="arquivo" accept="application/pdf,image/jpeg,image/png" class="form-control form-control-sm" required><div class="form-text">PDF, JPG ou PNG, até 10 MB.</div></div>
                                    <div class="col-md-8"><label><input type="checkbox" name="visivel_interessado" value="1"> O interessado pode ver</label></div>
                                    <div class="col-md-4 text-end"><button class="btn btn-sm btn-outline-primary">Juntar</button></div>
                                </form>
                            </details>
                        </div>
                    @endif
                </div>

                {{-- Processos anexados (tramitam dentro deste) --}}
                @if ($p->anexados->isNotEmpty())
                    <div class="card shadow-sm mb-4">
                        <div class="card-header"><strong><i class="bi bi-link-45deg"></i> Processos anexados</strong></div>
                        @foreach ($p->anexados as $ax)
                            <div class="card-body border-bottom small py-2">
                                <a href="{{ route('protocolo.show', $ax) }}" class="fw-semibold">{{ $ax->numero }}</a> · {{ $ax->tipo?->nome }} · {{ $ax->assunto }}
                                <ul class="mb-0 mt-1">
                                    @foreach ($ax->documentos as $axd)
                                        <li class="{{ $axd->cancelado() ? 'text-decoration-line-through text-muted' : '' }}"><a href="{{ route('protocolo.documentos.show', $axd) }}">{{ $axd->especieDescricao() }} – {{ $axd->titulo }}</a>
                                            <span class="text-muted">nº {{ $axd->numeroDocumento() }}</span></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- Campos a mais do tipo de processo --}}
                @if ($p->tipo->campos->where('ativo', true)->isNotEmpty())
                    @php $valoresCampos = $p->camposValores->pluck('valor', 'campo_id')->all(); @endphp
                    <div class="card shadow-sm mb-4">
                        <div class="card-header"><strong><i class="bi bi-ui-checks"></i> Dados do processo</strong></div>
                        <div class="card-body small">
                            <dl class="row mb-0">
                                @foreach ($p->tipo->campos->where('ativo', true) as $cp)
                                    <dt class="col-sm-4 fw-normal text-muted">{{ $cp->rotulo }}</dt><dd class="col-sm-8">{{ $cp->mostrar($valoresCampos[$cp->id] ?? null) }}</dd>
                                @endforeach
                            </dl>
                            @if ($abertoAqui && $p->emTramitacao())
                                <details class="mt-2"><summary>Editar os dados</summary>
                                    <form method="POST" action="{{ route('protocolo.campos', $p) }}" class="mt-2">@csrf @method('PUT')
                                        <select name="tipo_id" hidden><option value="{{ $p->tipo_id }}" selected></option></select>
                                        @include('protocolo.partials.campos', ['tipos' => collect([$p->tipo->setRelation('campos', $p->tipo->campos->where('ativo', true))]), 'valores' => $valoresCampos])
                                        <button class="btn btn-sm btn-outline-primary">Salvar dados</button>
                                    </form>
                                </details>
                            @endif
                        </div>
                    </div>
                @endif

                {{-- Funções no processo (sindicância, PAD, comissões) --}}
                @php $designacoesAtivas = $p->designacoes->whereNull('revogada_em'); @endphp
                @if ($designacoesAtivas->isNotEmpty() || $podeDesignar)
                    <div class="card shadow-sm mb-4">
                        <div class="card-header"><strong><i class="bi bi-people"></i> Comissão / funções no processo</strong></div>
                        <ul class="list-group list-group-flush small">
                            @forelse ($designacoesAtivas as $dg)
                                <li class="list-group-item d-flex justify-content-between gap-2">
                                    <span><strong>{{ $dg->usuario?->name }}</strong> – {{ $dg->funcao?->nome }}
                                        @if ($dg->funcao?->pode_tramitar)<span class="badge bg-light text-dark border">tramita</span>@endif
                                        <span class="d-block text-muted">{{ $dg->ato ? $dg->ato . ' · ' : '' }}designado(a) por {{ $dg->autor?->name }} em {{ $dg->created_at->format('d/m/Y') }}</span></span>
                                    @if ($podeDesignar)
                                        <form method="POST" action="{{ route('protocolo.designacoes.revogar', $dg) }}" onsubmit="this.motivo.value = prompt('Motivo da revogação (opcional):') || ''; return confirm('Revogar a designação?')">
                                            @csrf<input type="hidden" name="motivo"><button class="btn btn-link btn-sm p-0 text-danger">revogar</button></form>
                                    @endif
                                </li>
                            @empty
                                <li class="list-group-item text-muted">Ninguém designado.</li>
                            @endforelse
                        </ul>
                        @if ($podeDesignar)
                            <div class="card-body border-top">
                                <form method="POST" action="{{ route('protocolo.designar', $p) }}" class="row g-2 small">@csrf
                                    <div class="col-md-5"><select name="user_id" class="form-select form-select-sm" required>
                                        <option value="">Pessoa…</option>
                                        @foreach ($pessoasDesignaveis as $pd)<option value="{{ $pd->id }}">{{ $pd->name }}</option>@endforeach
                                    </select></div>
                                    <div class="col-md-4"><select name="funcao_id" class="form-select form-select-sm" required>
                                        @foreach ($funcoes as $fn)<option value="{{ $fn->id }}">{{ $fn->nome }}</option>@endforeach
                                    </select></div>
                                    <div class="col-md-3"><input name="ato" class="form-control form-control-sm" maxlength="200" placeholder="Ato (ex.: Portaria 12/2026)"></div>
                                    <div class="col-12"><button class="btn btn-sm btn-outline-primary">Designar</button>
                                        <span class="text-muted ms-2">Quem não é da equipe entra no Protocolo só para os processos em que foi designado.</span></div>
                                </form>
                            </div>
                        @endif
                    </div>
                @endif

                {{-- Relacionados (consulta) --}}
                <div class="card shadow-sm mb-4">
                    <div class="card-header"><strong><i class="bi bi-diagram-3"></i> Processos relacionados</strong></div>
                    <ul class="list-group list-group-flush small">
                        @forelse ($relacionados as $r)
                            <li class="list-group-item d-flex justify-content-between gap-2">
                                <span><a href="{{ route('protocolo.show', $r->outro) }}">{{ $r->outro->numero }}</a> · {{ $r->outro->tipo?->nome }} · {{ $r->outro->assunto }}
                                    @if ($r->motivo)<span class="d-block text-muted">{{ $r->motivo }}</span>@endif</span>
                                <form method="POST" action="{{ route('protocolo.relacionamentos.desfazer', $r) }}" onsubmit="return confirm('Desfazer o relacionamento?')">@csrf
                                    <button class="btn btn-link btn-sm p-0 text-danger">desfazer</button></form>
                            </li>
                        @empty
                            <li class="list-group-item text-muted">Nenhum processo relacionado.</li>
                        @endforelse
                    </ul>
                    <div class="card-body border-top">
                        <form method="POST" action="{{ route('protocolo.relacionar', $p) }}" class="row g-2 small">@csrf
                            <div class="col-md-4"><input name="numero" class="form-control form-control-sm" placeholder="Nº do processo (ex.: 12/2026)" required></div>
                            <div class="col-md-6"><input name="motivo" class="form-control form-control-sm" maxlength="500" placeholder="Por que se relacionam (opcional)"></div>
                            <div class="col-md-2"><button class="btn btn-sm btn-outline-primary w-100">Relacionar</button></div>
                        </form>
                    </div>
                </div>

                {{-- Publicações para os associados feitas a partir deste processo --}}
                @if ($p->publicacoes->isNotEmpty())
                    <div class="card shadow-sm mb-4 border-primary">
                        <div class="card-header bg-primary text-white"><strong><i class="bi bi-megaphone"></i> Publicações para os associados</strong></div>
                        <ul class="list-group list-group-flush small">
                            @foreach ($p->publicacoes as $pub)
                                <li class="list-group-item"><a href="{{ route('protocolo.publicacoes.show', $pub) }}">{{ $pub->titulo }}</a>
                                    <span class="text-muted">· {{ $pub->publicado_em->format('d/m/Y') }} · {{ $pub->total_destinatarios }} associado(s)</span>
                                    @if ($pub->retirada_em)<span class="badge bg-secondary">retirada</span>@endif</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Ciências --}}
                @php $cienciasProc = $p->ciencias->whereNull('documento_id'); @endphp
                @if ($cienciasProc->isNotEmpty())
                    <div class="card shadow-sm mb-4">
                        <div class="card-header"><strong><i class="bi bi-check2-circle"></i> Ciência no processo</strong></div>
                        <div class="card-body small">
                            @foreach ($cienciasProc as $c)
                                <span class="badge bg-light text-dark border mb-1">{{ $c->usuario?->name }}@if ($c->unidade) ({{ $c->unidade->sigla }})@endif · {{ $c->created_at->format('d/m H:i') }}</span>
                            @endforeach
                        </div>
                    </div>
                @endif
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
                            @if (!$p->anexado_a_id)
                                <details class="acao">
                                    <summary><i class="bi bi-link-45deg"></i> Anexar outro processo a este</summary>
                                    <form action="{{ route('protocolo.anexar', $p) }}" method="POST" onsubmit="return confirm('Anexar? O outro processo sai das caixas e passa a tramitar dentro deste. Só a Presidência desanexa.')">
                                        @csrf
                                        <input name="numero" class="form-control form-control-sm mb-2" required placeholder="Nº do processo a anexar (ex.: 15/2026)">
                                        <input name="motivo" class="form-control form-control-sm mb-2" maxlength="500" placeholder="Motivo (ex.: mesmo assunto e mesmo interessado)">
                                        <button class="btn btn-outline-dark btn-sm w-100">Anexar</button>
                                        <div class="text-muted mt-1">O outro processo também precisa estar aberto no seu setor.</div>
                                    </form>
                                </details>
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
                @endif

                @if ($unidade && (auth()->user()->unidadesProtocolo()->whereKey($unidade->id)->exists()))
                    <div class="card shadow-sm mb-4">
                        <div class="card-body small">
                            <details class="acao mb-0" @if ($anotacao) open @endif>
                                <summary><i class="bi bi-sticky"></i> Anotação do setor {{ $unidade->sigla }} <span class="text-muted fw-normal">(só o setor vê)</span></summary>
                                <form action="{{ route('protocolo.anotar', $p) }}" method="POST">
                                    @csrf
                                    <textarea name="texto" rows="2" maxlength="2000" class="form-control form-control-sm mb-2" placeholder="Lembrete interno do setor sobre este processo">{{ $anotacao?->texto }}</textarea>
                                    <label class="d-block mb-2"><input type="hidden" name="prioridade" value="0"><input type="checkbox" name="prioridade" value="1" @checked($anotacao?->prioridade)> Prioridade</label>
                                    <button class="btn btn-outline-secondary btn-sm w-100">Salvar anotação</button>
                                    <div class="text-muted mt-1">Deixe em branco e salve para apagar.</div>
                                </form>
                            </details>
                        </div>
                    </div>
                @endif

                @if ($abertoAqui && $p->emTramitacao())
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
