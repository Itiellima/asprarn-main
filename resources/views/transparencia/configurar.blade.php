@extends('layouts.main')

@section('title', 'ASPRA-RN - Transparência: períodos e instâncias')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h3 class="mb-0">Transparência: divulgação, períodos e instâncias</h3>
                <small class="text-muted">O Tesoureiro pede a divulgação e o Presidente dá o aval. Tudo fica na auditoria.</small>
            </div>
            <a href="{{ route('transparencia.index') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye"></i> Ver como o associado vê</a>
        </div>

        <div class="card shadow-sm mb-4" id="divulgacao">
            <div class="card-header text-white fw-semibold" style="background:#0a499c"><i class="bi bi-megaphone"></i> Divulgação aos associados</div>
            <div class="card-body">
                <p class="small text-muted mb-2">O associado só vê as contas de um período depois de aprovadas (Conselho Fiscal, Conselho Deliberativo ou Assembleia Geral)
                    <b>e</b> liberadas para divulgação: o <b>Tesoureiro</b> pede e o <b>Presidente</b> dá o aval.</p>
                @if ($tesouraria)
                    <div class="border rounded p-2 mb-3 bg-light">
                        <div class="fw-semibold small mb-1">Pedir a divulgação (Tesoureiro)</div>
                        <div class="d-flex flex-wrap gap-1 mb-2">
                            @foreach (array_diff_key($config->ligadas(), ['mandato' => 1]) as $k => $nome)
                                <a href="{{ route('transparencia.config.index', ['periodicidade' => $k]) }}#divulgacao" class="btn btn-sm {{ $k === $periodicidade ? 'btn-primary' : 'btn-outline-primary' }}">{{ $nome }}</a>
                            @endforeach
                        </div>
                        <form method="POST" action="{{ route('transparencia.config.divulgar') }}" class="d-flex flex-wrap gap-2 align-items-center">@csrf
                            <input type="hidden" name="periodicidade" value="{{ $periodicidade }}">
                            <select name="periodo" class="form-select form-select-sm w-auto" @disabled($paraDivulgar->isEmpty())>
                                @forelse ($paraDivulgar as $p)<option value="{{ $p['chave'] }}">{{ $p['nome'] }}</option>@empty<option>Nenhum período aprovado esperando divulgação</option>@endforelse
                            </select>
                            <button class="btn btn-sm btn-primary" @disabled($paraDivulgar->isEmpty())><i class="bi bi-send"></i> Pedir aval do Presidente</button>
                        </form>
                    </div>
                @endif
                <div class="table-responsive"><table class="table table-sm align-middle mb-0 small">
                    <thead class="table-light"><tr><th>Período</th><th>Situação</th><th>Pedido por</th><th>Aval</th><th style="width:22rem"></th></tr></thead>
                    <tbody>
                    @forelse ($publicacoes as $pub)
                        <tr>
                            <td class="fw-semibold">{{ $pub->nome }}</td>
                            <td><span class="badge text-bg-{{ $pub->statusCor() }}">{{ $pub->statusDescricao() }}</span>@if ($pub->motivo)<div class="text-muted">{{ $pub->motivo }}</div>@endif</td>
                            <td>{{ $pub->solicitante?->name }}<div class="text-muted">{{ $pub->pedido_em?->format('d/m/Y H:i') }}</div></td>
                            <td>{{ $pub->avalista?->name ?? '—' }}<div class="text-muted">{{ $pub->aval_em?->format('d/m/Y H:i') }}</div></td>
                            <td>
                                @if ($presidencia && $pub->status === \App\Models\Financeiro\Publicacao::AGUARDANDO)
                                    <form method="POST" action="{{ route('transparencia.config.decidir', $pub) }}" class="d-inline">@csrf<input type="hidden" name="acao" value="aval">
                                        <button class="btn btn-sm btn-success"><i class="bi bi-check2-circle"></i> Dar aval e divulgar</button></form>
                                    <details class="d-inline-block ms-1"><summary class="btn btn-sm btn-outline-danger">Recusar</summary>
                                        <form method="POST" action="{{ route('transparencia.config.decidir', $pub) }}" class="mt-1">@csrf<input type="hidden" name="acao" value="recusar">
                                            <input name="motivo" class="form-control form-control-sm mb-1" placeholder="Motivo da recusa" required minlength="10"><button class="btn btn-sm btn-danger">Recusar</button></form></details>
                                @elseif ($presidencia && $pub->status === \App\Models\Financeiro\Publicacao::PUBLICADA)
                                    <details><summary class="text-danger" style="cursor:pointer">Suspender a divulgação</summary>
                                        <form method="POST" action="{{ route('transparencia.config.decidir', $pub) }}" class="mt-1">@csrf<input type="hidden" name="acao" value="suspender">
                                            <input name="motivo" class="form-control form-control-sm mb-1" placeholder="Motivo" required minlength="10"><button class="btn btn-sm btn-outline-danger">Suspender</button></form></details>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-muted text-center py-3">Nenhum pedido de divulgação ainda.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </div>
        </div>

        @if ($presidencia)
        <div class="card shadow-sm mb-4" id="periodos">
            <div class="card-header text-white fw-semibold" style="background:#0a499c"><i class="bi bi-calendar3"></i> Períodos que o associado pode escolher</div>
            <div class="card-body">
                <form method="POST" action="{{ route('transparencia.config.periodos') }}">@csrf
                    <div class="d-flex flex-wrap gap-3 mb-2">
                        @foreach (\App\Models\Financeiro\TransparenciaConfig::PERIODICIDADES as $k => $nome)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="periodicidades[]" value="{{ $k }}" id="per-{{ $k }}" @checked(array_key_exists($k, $config->ligadas())) @disabled($k === 'anual')>
                                <label class="form-check-label" for="per-{{ $k }}">{{ $nome }}</label>
                            </div>
                        @endforeach
                    </div>
                    <div class="small text-muted mb-2">O anual é o previsto no Estatuto e fica sempre ligado. Mensal, bimestral, trimestral, quadrimestral e semestral só mostram períodos com todos os meses aprovados.</div>
                    <button class="btn btn-sm btn-primary">Salvar períodos</button>
                </form>
            </div>
        </div>

        <div class="card shadow-sm mb-4" id="registrar">
            <div class="card-header text-white fw-semibold" style="background:#0a499c"><i class="bi bi-patch-check"></i> Registrar decisão do Conselho Deliberativo ou da Assembleia Geral</div>
            <div class="card-body">
                <div class="alert alert-light border small">
                    Ordem das instâncias: <b>Conselho Fiscal</b> → <b>Conselho Deliberativo</b> (quando o Conselho Fiscal não aprova ou falta) → <b>Assembleia Geral</b> (instância máxima).
                    Para cada mês vale a decisão da instância mais alta. O associado vê o selo de quem aprovou e pode baixar a ata.
                </div>
                <form method="POST" action="{{ route('transparencia.config.registrar') }}" enctype="multipart/form-data" class="row g-2">@csrf
                    <div class="col-md-3"><label class="form-label small">Instância</label>
                        <select name="instancia" class="form-select form-select-sm">@foreach (\App\Models\Financeiro\DecisaoInstancia::INSTANCIAS as $k => [$nome])<option value="{{ $k }}" @selected(old('instancia') === $k)>{{ $nome }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label small">Sobre</label>
                        <select name="tipo" class="form-select form-select-sm">@foreach (\App\Models\Financeiro\DecisaoInstancia::TIPOS as $k => $nome)<option value="{{ $k }}" @selected(old('tipo') === $k)>{{ $nome }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label small">Do mês</label><input type="month" name="inicio" value="{{ old('inicio') }}" class="form-control form-control-sm" required></div>
                    <div class="col-md-3"><label class="form-label small">Até o mês</label><input type="month" name="fim" value="{{ old('fim') }}" class="form-control form-control-sm" required></div>
                    <div class="col-md-4"><label class="form-label small">Nome <span class="text-muted">(obrigatório no mandato, ex.: Mandato 2023–2026)</span></label><input name="descricao" value="{{ old('descricao') }}" class="form-control form-control-sm" maxlength="150"></div>
                    <div class="col-md-2"><label class="form-label small">Data da reunião/assembleia</label><input type="date" name="data_decisao" value="{{ old('data_decisao') }}" class="form-control form-control-sm" required></div>
                    <div class="col-md-3"><label class="form-label small">Resultado</label>
                        <select name="resultado" class="form-select form-select-sm">@foreach (\App\Models\Financeiro\DecisaoInstancia::RESULTADOS as $k => [$nome])<option value="{{ $k }}" @selected(old('resultado') === $k)>{{ $nome }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label small">Ata (PDF)</label><input type="file" name="ata" accept="application/pdf" class="form-control form-control-sm"></div>
                    <div class="col-12"><label class="form-label small">Observação (opcional; ex.: ressalvas)</label><textarea name="observacao" rows="2" class="form-control form-control-sm" maxlength="2000">{{ old('observacao') }}</textarea></div>
                    <div class="col-12"><button class="btn btn-sm btn-primary"><i class="bi bi-check-lg"></i> Registrar decisão</button></div>
                </form>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header fw-semibold">Decisões registradas</div>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0 small">
                <thead class="table-light"><tr><th>Instância</th><th>Contas</th><th>Período</th><th>Decisão</th><th>Ata</th><th>Registrado por</th><th></th></tr></thead>
                <tbody>
                @forelse ($decisoes as $d)
                    <tr>
                        <td>{{ $d->instanciaNome() }}</td>
                        <td>{{ $d->descricao }}<div class="text-muted">{{ \App\Models\Financeiro\DecisaoInstancia::TIPOS[$d->tipo] ?? $d->tipo }}</div></td>
                        <td>{{ $d->periodoDescricao() }}</td>
                        <td><span class="badge text-bg-{{ $d->resultadoCor() }}">{{ \App\Models\Financeiro\DecisaoInstancia::RESULTADOS[$d->resultado][0] }}</span> em {{ $d->data_decisao->format('d/m/Y') }}
                            @if ($d->observacao)<div class="text-muted">{{ $d->observacao }}</div>@endif</td>
                        <td>@if ($d->ata_caminho)<a href="{{ route('transparencia.ata', $d) }}"><i class="bi bi-file-earmark-pdf"></i> Baixar</a>@else<span class="text-muted">—</span>@endif</td>
                        <td>{{ $d->autor?->name }}<div class="text-muted">{{ $d->created_at->format('d/m/Y H:i') }}</div></td>
                        <td>
                            <details><summary class="text-danger" style="cursor:pointer">Apagar</summary>
                                <form method="POST" action="{{ route('transparencia.config.apagar', $d) }}" class="mt-1">@csrf @method('DELETE')
                                    <input name="motivo" class="form-control form-control-sm mb-1" placeholder="Motivo (registro errado, etc.)" required minlength="10">
                                    <button class="btn btn-sm btn-outline-danger">Apagar registro</button></form></details>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted text-center py-3">Nenhuma decisão registrada. Enquanto isso, vale a decisão do Conselho Fiscal.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>
        @endif
    </div>
@endsection
