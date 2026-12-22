@extends('layouts.main')

@section('title', 'ASPRA-RN - Prestação de contas ' . $p->competenciaDescricao())

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    @php
        $real = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
        $r = $p->resumo;
        $validas = $p->assinaturas->whereNull('invalidada_em');
        $votos = $validas->where('papel', 'conselheiro');
        $invalidadas = $p->assinaturas->whereNotNull('invalidada_em');
    @endphp

    <div class="container py-4">
        <a href="{{ route('prestacoes.index') }}" class="btn btn-link px-0 mb-2"><i class="bi bi-arrow-left"></i> Prestações de contas</a>

        @if ($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif

        @if ($divergente)
            <div class="alert alert-danger">
                <i class="bi bi-exclamation-octagon me-1"></i>
                <strong>Atenção:</strong> os lançamentos deste mês foram alterados depois do envio ao Conselho Fiscal.
                Os números de hoje não conferem com o documento enviado.
                @if ($p->ajusteAberto()) Há um ajuste aberto: ao encerrar, a prestação volta para nova análise.
                @else O tesoureiro ou o presidente precisa liberar e encerrar um ajuste (com o motivo) para reenviar. @endif
            </div>
        @endif

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h3 class="mb-0">Prestação de contas – {{ $p->competenciaDescricao() }}</h3>
                <small class="text-muted">
                    Preparada por {{ $p->preparador?->name ?? '—' }}
                    @if ($p->enviado_em) · enviada em {{ $p->enviado_em->format('d/m/Y H:i') }} por {{ $p->enviador?->name }} @endif
                    · código de conferência <strong>{{ $p->codigoVerificacao() }}</strong>
                </small>
            </div>
            <div class="text-end">
                <span class="badge fs-6 bg-{{ $p->statusCor() }}">{{ $p->statusDescricao() }}</span>
                @unless ($p->rascunho())
                    <div><a href="{{ route('prestacoes.imprimir', $p) }}" target="_blank" class="btn btn-sm btn-outline-secondary mt-2"><i class="bi bi-printer me-1"></i> Imprimir / PDF</a></div>
                @endunless
            </div>
        </div>

        @if ($p->emAnalise() && $p->prazo_parecer)
            <div class="alert {{ $p->prazo_parecer->isPast() ? 'alert-danger' : 'alert-light border' }} small py-2">
                <i class="bi bi-calendar-check me-1"></i>
                Prazo do parecer do Conselho Fiscal: <strong>{{ $p->prazo_parecer->format('d/m/Y') }}</strong>
                (10 dias do recebimento – Estatuto, art. 42, "b")@if ($p->prazo_parecer->isPast()) – <strong>vencido</strong>@endif.
            </div>
        @endif
        @if ($p->status === 'reprovada')
            <div class="alert alert-danger small py-2">
                <i class="bi bi-exclamation-triangle me-1"></i>
                Balancete não aprovado. Prazo para regularização: até <strong>{{ $p->prazo_regularizacao?->format('d/m/Y') }}</strong>
                (pelo menos 15 dias – Estatuto, art. 42, "c"). Cabe recurso do Presidente Executivo ao Conselho Deliberativo
                e à Assembleia Geral (art. 42, §1º).
            </div>
        @endif

        <div class="row g-3 mb-4">
            @foreach ([
                ['Saldo no início do mês', $r['saldo_inicial'], 'secondary'],
                ['Receitas', $r['receitas'], 'success'],
                ['Despesas', $r['despesas'], 'danger'],
                ['Saldo no fim do mês', $r['saldo_final'], 'primary'],
            ] as [$titulo, $valor, $cor])
                <div class="col-6 col-lg-3">
                    <div class="card shadow-sm border-0 border-start border-4 border-{{ $cor }} h-100">
                        <div class="card-body py-2">
                            <small class="text-muted">{{ $titulo }}</small>
                            <div class="fs-5 fw-semibold">{{ $real($valor) }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        @if ($p->nota_tesouraria)
            <div class="alert alert-light border small" style="white-space: pre-line"><strong>Nota da tesouraria:</strong> {{ $p->nota_tesouraria }}</div>
        @endif

        {{-- Ações da tesouraria --}}
        @if ($ehTesouraria && $p->rascunho())
            <div class="card shadow-sm border-primary mb-4">
                <div class="card-body row g-2 align-items-end">
                    <div class="col-md-6 small">
                        Confira os números. Se lançar algo no mês, clique em <strong>Atualizar números</strong>.
                        Ao assinar, o mês fica travado no financeiro. A prestação vai ao Conselho Fiscal quando o
                        <strong>Presidente Executivo</strong> e o <strong>Diretor Financeiro</strong> tiverem assinado (Estatuto, art. 34, "q").
                    </div>
                    <div class="col-md-2">
                        <form action="{{ route('prestacoes.preparar') }}" method="POST">
                            @csrf
                            <input type="hidden" name="competencia" value="{{ $p->competencia->format('Y-m') }}">
                            <button class="btn btn-outline-primary btn-sm w-100">Atualizar números</button>
                        </form>
                    </div>
                    <div class="col-md-4">
                        <form action="{{ route('prestacoes.enviar', $p) }}" method="POST" class="d-flex gap-2"
                            onsubmit="return confirm('Assinar a prestação de {{ $p->competenciaDescricao() }}? O mês ficará travado.')">
                            @csrf
                            <input type="password" name="senha" class="form-control form-control-sm" placeholder="Sua senha" required autocomplete="current-password">
                            <button class="btn btn-success btn-sm text-nowrap"><i class="bi bi-pen me-1"></i>Assinar</button>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        @if ($p->aguardandoCoassinatura())
            <div class="card shadow-sm border-primary mb-4">
                <div class="card-body row g-2 align-items-center">
                    <div class="col-md-8 small">
                        @foreach ($p->assinaturasValidas()->whereIn('papel', array_keys(\App\Models\PrestacaoContas::ASSINATURAS_ENVIO))->get() as $a)
                            <div><i class="bi bi-check-circle text-success me-1"></i>Assinado por <strong>{{ $a->nome }}</strong> ({{ $a->papelDescricao() }}) em {{ $a->assinado_em->format('d/m/Y H:i') }}</div>
                        @endforeach
                        @foreach ($p->assinaturasEnvioPendentes() as $papel)
                            <div><i class="bi bi-hourglass-split text-warning me-1"></i>Falta: <strong>{{ \App\Models\PrestacaoContas::ASSINATURAS_ENVIO[$papel]['nome'] }}</strong></div>
                        @endforeach
                    </div>
                    @if ($podeCoassinar)
                        <div class="col-md-4">
                            <form action="{{ route('prestacoes.enviar', $p) }}" method="POST" class="d-flex gap-2">
                                @csrf
                                <input type="password" name="senha" class="form-control form-control-sm" placeholder="Sua senha" required autocomplete="current-password">
                                <button class="btn btn-success btn-sm text-nowrap"><i class="bi bi-send me-1"></i>Assinar e enviar</button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card shadow-sm mb-4">
                    <div class="card-header"><strong>Despesas do mês</strong> <small class="text-muted">({{ $despesas->count() }})</small></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="table-light"><tr><th>Data</th><th>Descrição</th><th>Categoria</th><th class="text-end">Valor</th></tr></thead>
                            <tbody>
                                @forelse ($despesas as $l)
                                    <tr>
                                        <td class="text-nowrap">{{ $l->data_pagamento->format('d/m') }}</td>
                                        <td>{{ $l->descricao }} @if ($l->conta)<span class="text-muted">· {{ $l->conta->nome }}</span>@endif</td>
                                        <td>{{ $l->categoria_nome ?: '—' }}</td>
                                        <td class="text-end text-nowrap">{{ $real($l->valor) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-muted text-center">Nenhuma despesa paga no mês.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card shadow-sm mb-4">
                    <div class="card-header"><strong>Receitas do mês</strong></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="table-light"><tr><th>Origem</th><th>Categoria</th><th class="text-end">Valor</th></tr></thead>
                            <tbody>
                                @foreach ($receitasAssociados as $categoria => $g)
                                    <tr>
                                        <td>Pagamentos de associados <span class="text-muted">({{ $g['qtd'] }})</span></td>
                                        <td>{{ $categoria }}</td>
                                        <td class="text-end text-nowrap">{{ $real($g['valor']) }}</td>
                                    </tr>
                                @endforeach
                                @foreach ($receitasAvulsas as $l)
                                    <tr>
                                        <td>{{ $l->data_pagamento->format('d/m') }} · {{ $l->descricao }}</td>
                                        <td>{{ $l->categoria_nome ?: '—' }}</td>
                                        <td class="text-end text-nowrap">{{ $real($l->valor) }}</td>
                                    </tr>
                                @endforeach
                                @if ($receitasAssociados->isEmpty() && $receitasAvulsas->isEmpty())
                                    <tr><td colspan="3" class="text-muted text-center">Nenhuma receita no mês.</td></tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card shadow-sm">
                    <div class="card-header"><strong>Por conta bancária</strong></div>
                    <ul class="list-group list-group-flush small">
                        @forelse ($r['por_conta'] as $conta => $c)
                            <li class="list-group-item d-flex justify-content-between">
                                <span>{{ $conta }}</span>
                                <span><span class="text-success">+{{ $real($c['entradas']) }}</span> · <span class="text-danger">−{{ $real($c['saidas']) }}</span></span>
                            </li>
                        @empty
                            <li class="list-group-item text-muted">Sem movimento.</li>
                        @endforelse
                    </ul>
                </div>
            </div>

            <div class="col-lg-5">
                {{-- Votos e assinaturas --}}
                <div class="card shadow-sm mb-4">
                    <div class="card-header d-flex justify-content-between">
                        <strong>Assinaturas</strong>
                        @if ($p->qtd_conselheiros) <small class="text-muted">{{ $votos->count() }} de {{ $p->qtd_conselheiros }} conselheiro(s)</small> @endif
                    </div>
                    <ul class="list-group list-group-flush">
                        @forelse ($validas as $a)
                            <li class="list-group-item small">
                                <div class="d-flex justify-content-between">
                                    <strong>{{ $a->nome }}</strong>
                                    <span class="text-muted">{{ $a->papelDescricao() }}</span>
                                </div>
                                @if ($a->voto)
                                    <span class="badge bg-{{ $a->voto === 'aprovo' ? 'success' : ($a->voto === 'reprovo' ? 'danger' : 'info') }}">{{ $a->votoDescricao() }}</span>
                                @endif
                                @if ($a->parecer) <div class="mt-1" style="white-space: pre-line">{{ $a->parecer }}</div> @endif
                                <div class="text-muted mt-1">Assinado em {{ $a->assinado_em->format('d/m/Y H:i') }} · código {{ $a->codigo }}</div>
                            </li>
                        @empty
                            <li class="list-group-item small text-muted">Ainda sem assinaturas.</li>
                        @endforelse
                    </ul>
                </div>

                @if ($p->qtd_conselheiros)
                    <div class="card shadow-sm mb-4">
                        <div class="card-header"><strong>Votação do Conselho Fiscal</strong> <small class="text-muted">(Estatuto, arts. 41 e 44)</small></div>
                        <div class="card-body small">
                            <div class="d-flex justify-content-around text-center mb-2">
                                <div><div class="fs-4 text-success fw-semibold">{{ $apuracao['favor'] }}</div>a favor</div>
                                <div><div class="fs-4 text-danger fw-semibold">{{ $apuracao['contra'] }}</div>contra</div>
                                <div><div class="fs-4 fw-semibold">{{ $apuracao['faltam_votar'] }}</div>faltam votar</div>
                            </div>
                            <div class="progress mb-2" style="height: 8px" title="Ratificação: {{ $apuracao['concordantes'] }} de {{ \App\Models\PrestacaoContas::MAIORIA_EFETIVOS }}">
                                <div class="progress-bar bg-primary" style="width: {{ min($apuracao['concordantes'] / \App\Models\PrestacaoContas::MAIORIA_EFETIVOS * 100, 100) }}%"></div>
                            </div>
                            <div class="text-muted">
                                Votam os membros efetivos ({{ $votantes->pluck('name')->join(', ') ?: 'nenhum com cargo definido' }}).
                                O presidente do Conselho só vota no empate. O parecer vale com a ratificação de
                                {{ \App\Models\PrestacaoContas::MAIORIA_EFETIVOS }} dos {{ \App\Models\PrestacaoContas::MEMBROS_EFETIVOS }} membros efetivos
                                ({{ $apuracao['concordantes'] }} até agora).
                                @if ($p->emAnalise() && $apuracao['empate'] && $apuracao['faltam_votar'] === 0)
                                    <strong class="text-warning">Empate: aguardando o voto do presidente do Conselho.</strong>
                                @elseif ($p->emAnalise() && $apuracao['vencedor'] && $apuracao['faltam_para_maioria'] > 0 && $apuracao['faltam_votar'] === 0)
                                    <strong class="text-warning">Falta a ratificação do presidente do Conselho para somar a maioria dos efetivos.</strong>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                @if ($presideConselho && $p->emAnalise() && !$jaVotou && $apuracao['votos'] > 0 && $apuracao['faltam_votar'] === 0
                    && ($apuracao['empate'] || ($apuracao['vencedor'] && $apuracao['faltam_para_maioria'] > 0)))
                    @php
                        $opcoes = $apuracao['empate'] ? \App\Models\PrestacaoContas::VOTOS
                            : collect(\App\Models\PrestacaoContas::VOTOS)->filter(fn ($r, $v) => ($apuracao['vencedor'] === 'contra') === ($v === 'reprovo'))->all();
                    @endphp
                    <div class="card shadow-sm border-warning mb-4">
                        <div class="card-header bg-warning"><strong>{{ $apuracao['empate'] ? 'Voto de desempate' : 'Ratificar o parecer da maioria' }}</strong> (presidente do Conselho)</div>
                        <div class="card-body">
                            <form action="{{ route('prestacoes.votarPresidenteConselho', $p) }}" method="POST">
                                @csrf
                                @foreach ($opcoes as $valor => $rotulo)
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="voto" id="pcf_{{ $valor }}" value="{{ $valor }}" required>
                                        <label class="form-check-label" for="pcf_{{ $valor }}">{{ $rotulo }}</label>
                                    </div>
                                @endforeach
                                <textarea name="parecer" rows="2" class="form-control form-control-sm my-2" placeholder="Parecer (obrigatório com ressalvas ou reprovação)"></textarea>
                                <input type="password" name="senha" class="form-control form-control-sm mb-2" placeholder="Sua senha (assinatura)" required autocomplete="current-password">
                                <button class="btn btn-warning w-100">Assinar</button>
                            </form>
                        </div>
                    </div>
                @endif

                @if ($votaNoConselho && $p->emAnalise() && !$jaVotou && !$p->ajusteAberto())
                    <div class="card shadow-sm border-success mb-4">
                        <div class="card-header bg-success text-white"><strong>Seu voto</strong></div>
                        <div class="card-body">
                            <form action="{{ route('prestacoes.votar', $p) }}" method="POST">
                                @csrf
                                @foreach (\App\Models\PrestacaoContas::VOTOS as $valor => $rotulo)
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="voto" id="voto_{{ $valor }}" value="{{ $valor }}" required @checked(old('voto') === $valor)>
                                        <label class="form-check-label" for="voto_{{ $valor }}">{{ $rotulo }}</label>
                                    </div>
                                @endforeach
                                <label class="form-label small mt-2" for="parecer">Parecer (obrigatório com ressalvas ou reprovação)</label>
                                <textarea name="parecer" id="parecer" rows="3" maxlength="5000" class="form-control mb-2">{{ old('parecer') }}</textarea>
                                <input type="password" name="senha" class="form-control mb-2" placeholder="Sua senha (assinatura)" required autocomplete="current-password">
                                <button class="btn btn-success w-100"><i class="bi bi-pen me-1"></i> Assinar voto</button>
                            </form>
                        </div>
                    </div>
                @endif

                @if ($ehPresidente && $p->concluida() && !$validas->contains('papel', 'presidente_ciencia'))
                    <div class="card shadow-sm mb-4">
                        <div class="card-body">
                            <form action="{{ route('prestacoes.ciencia', $p) }}" method="POST" class="d-flex gap-2">
                                @csrf
                                <input type="password" name="senha" class="form-control form-control-sm" placeholder="Sua senha" required autocomplete="current-password">
                                <button class="btn btn-dark btn-sm text-nowrap">Dar ciência (presidente)</button>
                            </form>
                        </div>
                    </div>
                @endif

                {{-- Fase 4: assinatura qualificada (RUK ou gov.br) do documento impresso --}}
                @php $docsAssinatura = \App\Models\AssinaturaDocumento::where('origem_type', $p->getMorphClass())->where('origem_id', $p->id)->latest()->get(); @endphp
                @if (\App\Services\Assinaturas\AssinaturaService::podeGerenciar(auth()->user()) && ($p->concluida() || $docsAssinatura->isNotEmpty()))
                    <div class="card shadow-sm mb-4">
                        <div class="card-header"><strong>Assinatura digital (RUK ou gov.br)</strong></div>
                        <div class="card-body small">
                            @foreach ($docsAssinatura as $d)
                                <div class="mb-1"><a href="{{ route('assinaturas.show', $d) }}">{{ $d->titulo }}</a>
                                    <span class="badge bg-{{ $d->statusCor() }}">{{ $d->statusDescricao() }}</span></div>
                            @endforeach
                            @if ($p->concluida())
                                <a href="{{ route('assinaturas.create', ['prestacao' => $p->id]) }}" class="btn btn-outline-primary btn-sm mt-1">
                                    <i class="bi bi-pen me-1"></i> Colher assinaturas digitais do documento
                                </a>
                                <div class="text-muted mt-1">Além das assinaturas internas acima, o PDF impresso pode ser assinado na RUK ou no gov.br.</div>
                            @endif
                        </div>
                    </div>
                @endif

                {{-- Ajuste em mês fechado: liberado com motivo pelo tesoureiro ou presidente, tudo auditado --}}
                @if (($podeAjustar && in_array($p->status, \App\Models\PrestacaoContas::TRAVADAS, true)) || $p->ajustes->isNotEmpty())
                    <div class="card shadow-sm mb-4 {{ $p->ajusteAberto() ? 'border-warning' : '' }}">
                        <div class="card-header"><strong>Ajustes no mês fechado</strong></div>
                        <div class="card-body small">
                            @php $aberto = $p->ajusteAberto(); @endphp
                            @if ($aberto)
                                <div class="alert alert-warning py-2">
                                    <strong>Ajuste aberto</strong> por {{ $aberto->liberado_por_nome }} em {{ $aberto->liberado_em->format('d/m/Y H:i') }}.
                                    Motivo: {{ $aberto->motivo }}. Os lançamentos do mês podem ser corrigidos no financeiro; a votação fica suspensa.
                                </div>
                                @if ($podeAjustar)
                                    <form action="{{ route('prestacoes.encerrarAjuste', $p) }}" method="POST" class="d-flex gap-2 mb-2">
                                        @csrf
                                        <input type="password" name="senha" class="form-control form-control-sm" placeholder="Sua senha" required autocomplete="current-password">
                                        <button class="btn btn-warning btn-sm text-nowrap">Encerrar ajuste</button>
                                    </form>
                                @endif
                            @elseif ($podeAjustar && in_array($p->status, \App\Models\PrestacaoContas::TRAVADAS, true))
                                <form action="{{ route('prestacoes.liberarAjuste', $p) }}" method="POST" class="mb-2">
                                    @csrf
                                    <textarea name="motivo" rows="2" class="form-control form-control-sm mb-2" required minlength="10"
                                        placeholder="Motivo (ex.: o Conselho Fiscal determinou a correção da categoria da despesa de 12/11)"></textarea>
                                    <button class="btn btn-outline-warning btn-sm">Liberar ajuste</button>
                                </form>
                                <div class="text-muted mb-2">Somente o tesoureiro ou o presidente. Quem alterou, quando e o quê fica registrado. Se os números mudarem, a prestação volta para o Conselho.</div>
                            @endif

                            @foreach ($p->ajustes as $ajuste)
                                <div class="border-top pt-2 mt-2">
                                    <div><strong>{{ $ajuste->liberado_por_nome }}</strong> liberou em {{ $ajuste->liberado_em->format('d/m/Y H:i') }}</div>
                                    <div>Motivo: {{ $ajuste->motivo }}</div>
                                    @if ($ajuste->encerrado_em)
                                        <div class="text-muted">Encerrado por {{ $ajuste->encerrador?->name }} em {{ $ajuste->encerrado_em->format('d/m/Y H:i') }}
                                            – {{ $ajuste->alterou_numeros ? 'números alterados, prestação reenviada' : 'sem mudança nos números' }}</div>
                                    @endif
                                    @php $alteracoes = $alteracoesAjustes[$ajuste->id] ?? collect(); @endphp
                                    @if ($alteracoes->isNotEmpty())
                                        <ul class="mb-0 mt-1">
                                            @foreach ($alteracoes as $alt)
                                                <li>
                                                    {{ $alt->created_at->format('d/m H:i') }} · {{ $alt->user_nome }} · {{ $alt->eventoDescricao() }}: {{ $alt->recurso_descricao }}
                                                    @if ($alt->evento === 'alterado')
                                                        <span class="text-muted">({{ collect($alt->diferencas())->map(fn ($d, $campo) => $campo . ': ' . (is_scalar($d[0]) ? $d[0] : '—') . ' → ' . (is_scalar($d[1]) ? $d[1] : '—'))->join('; ') }})</span>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Esclarecimentos --}}
                <div class="card shadow-sm mb-4">
                    <div class="card-header"><strong>Esclarecimentos</strong></div>
                    <ul class="list-group list-group-flush">
                        @forelse ($p->esclarecimentos as $e)
                            <li class="list-group-item small">
                                <div><strong>{{ $e->autor?->name ?? 'Conselheiro' }}</strong> <span class="text-muted">perguntou em {{ $e->created_at->format('d/m/Y H:i') }}</span></div>
                                <div style="white-space: pre-line">{{ $e->pergunta }}</div>
                                @if ($e->respondido_em)
                                    <div class="mt-2 p-2 bg-light rounded">
                                        <strong>{{ $e->respondente?->name ?? 'Tesouraria' }}</strong> <span class="text-muted">respondeu em {{ $e->respondido_em->format('d/m/Y H:i') }}</span>
                                        <div style="white-space: pre-line">{{ $e->resposta }}</div>
                                    </div>
                                @elseif ($ehTesouraria)
                                    <form action="{{ route('prestacoes.responder', $e) }}" method="POST" class="mt-2">
                                        @csrf
                                        <textarea name="resposta" rows="2" class="form-control form-control-sm mb-1" required placeholder="Resposta da tesouraria"></textarea>
                                        <button class="btn btn-sm btn-primary">Responder</button>
                                    </form>
                                @else
                                    <div class="text-warning mt-1"><i class="bi bi-hourglass-split"></i> Aguardando resposta da tesouraria</div>
                                @endif
                            </li>
                        @empty
                            <li class="list-group-item small text-muted">Nenhuma pergunta.</li>
                        @endforelse
                    </ul>
                    @if ($ehConselheiro && $p->emAnalise())
                        <div class="card-body border-top">
                            <form action="{{ route('prestacoes.perguntar', $p) }}" method="POST">
                                @csrf
                                <textarea name="pergunta" rows="2" maxlength="3000" class="form-control form-control-sm mb-2" required
                                    placeholder="Ex.: qual a nota fiscal da despesa com manutenção do dia 12?"></textarea>
                                <button class="btn btn-sm btn-outline-primary">Pedir esclarecimento</button>
                            </form>
                        </div>
                    @endif
                </div>

                @if ($ehTesouraria && $p->status === 'reprovada')
                    <div class="card shadow-sm border-danger mb-4">
                        <div class="card-body">
                            <form action="{{ route('prestacoes.reabrir', $p) }}" method="POST">
                                @csrf
                                <label class="form-label small" for="motivo">Reabrir para regularização</label>
                                <textarea name="motivo" id="motivo" rows="2" class="form-control form-control-sm mb-2" required placeholder="O que será corrigido"></textarea>
                                <button class="btn btn-outline-danger btn-sm">Reabrir</button>
                            </form>
                        </div>
                    </div>
                @endif

                @if ($invalidadas->isNotEmpty())
                    <details class="small text-muted">
                        <summary>{{ $invalidadas->count() }} assinatura(s) de envios anteriores (invalidadas na reabertura)</summary>
                        <ul class="mt-2">
                            @foreach ($invalidadas as $a)
                                <li>{{ $a->nome }} ({{ $a->papelDescricao() }}{{ $a->voto ? ': ' . $a->votoDescricao() : '' }}) em {{ $a->assinado_em->format('d/m/Y H:i') }}</li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </div>
        </div>
    </div>
@endsection
