@extends('financeiro.components.layout')

@section('financeiro-content-header')
    Cobranças aos associados
@endsection

@section('financeiro-content')
    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="small">Provedor: <strong>{{ \App\Models\CobrancaConfig::PROVEDORES[$config->provedor][0] }}</strong>
            @if ($config->provedor === 'asaas')<span class="badge bg-{{ $config->ambiente === 'producao' ? 'success' : 'warning text-dark' }}">{{ $config->ambiente === 'producao' ? 'produção' : 'teste (sandbox)' }}</span>@endif</div>
        <a href="{{ route('cobrancas.config') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-gear"></i> Tipos, preços e integração bancária</a>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4"><div class="card card-body py-2"><div class="small text-muted">Em aberto</div><div class="fs-5 fw-semibold">R$ {{ number_format($totais['aberto'], 2, ',', '.') }}</div></div></div>
        <div class="col-md-4"><div class="card card-body py-2"><div class="small text-muted">Vencido</div><div class="fs-5 fw-semibold text-danger">R$ {{ number_format($totais['vencido'], 2, ',', '.') }}</div></div></div>
        <div class="col-md-4"><div class="card card-body py-2"><div class="small text-muted">Recebido neste mês</div><div class="fs-5 fw-semibold text-success">R$ {{ number_format($totais['recebido_mes'], 2, ',', '.') }}</div></div></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <form method="POST" action="{{ route('cobrancas.store') }}" class="card h-100">@csrf
                <div class="card-header bg-primary text-white"><strong>Nova cobrança</strong></div>
                <div class="card-body row g-2 small">
                    <div class="col-md-6"><label class="form-label">Associado (CPF ou matrícula)</label><input name="associado" class="form-control form-control-sm" required value="{{ old('associado') }}"></div>
                    <div class="col-md-6"><label class="form-label">Tipo</label><select name="tipo_id" class="form-select form-select-sm">@foreach ($tipos->where('ativo', true) as $t)<option value="{{ $t->id }}">{{ $t->nome }} – R$ {{ number_format($t->valor, 2, ',', '.') }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label">Valor (vazio = preço do tipo)</label><input name="valor" type="number" step="0.01" min="0.01" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label">Mês de referência</label><input name="competencia" type="month" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label">Vencimento</label><input name="vencimento" type="date" class="form-control form-control-sm"></div>
                    <div class="col-12"><label class="form-label">Descrição (opcional)</label><input name="descricao" class="form-control form-control-sm" maxlength="300"></div>
                </div>
                <div class="card-footer text-end"><button class="btn btn-sm btn-primary">Criar cobrança</button></div>
            </form>
        </div>
        <div class="col-lg-6">
            <form method="POST" action="{{ route('cobrancas.lote') }}" class="card h-100" onsubmit="return confirm('Gerar as cobranças para todos os associados do filtro?')">@csrf
                <div class="card-header"><strong>Gerar em lote</strong> <span class="small text-muted">(ex.: mensalidade do mês)</span></div>
                <div class="card-body row g-2 small">
                    <div class="col-md-6"><label class="form-label">Tipo</label><select name="tipo_id" class="form-select form-select-sm">@foreach ($tipos->where('ativo', true) as $t)<option value="{{ $t->id }}">{{ $t->nome }} – R$ {{ number_format($t->valor, 2, ',', '.') }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label">Mês</label><input name="competencia" type="month" class="form-control form-control-sm" value="{{ now()->format('Y-m') }}"></div>
                    <div class="col-md-3"><label class="form-label">Vencimento</label><input name="vencimento" type="date" class="form-control form-control-sm"></div>
                    <div class="col-md-6"><label class="form-label">Regional</label><select name="regional_id" class="form-select form-select-sm"><option value="">Todas</option>@foreach ($regionais as $r)<option value="{{ $r->id }}">{{ $r->nome }}</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label">Situação militar</label><select name="situacao_militar" class="form-select form-select-sm"><option value="">Todas</option>@foreach (\App\Support\Opcoes::de('situacao_militar') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                    <div class="col-12"><div class="form-check"><input type="hidden" name="sem_folha" value="0"><input class="form-check-input" type="checkbox" name="sem_folha" value="1" id="semf" checked>
                        <label class="form-check-label" for="semf">Pular quem veio descontado na última folha do governo importada</label></div>
                        <div class="text-muted">Quem já pagou ou já tem cobrança do mês também é pulado.</div></div>
                </div>
                <div class="card-footer text-end"><button class="btn btn-sm btn-outline-primary">Gerar cobranças</button></div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <form class="row g-2 align-items-end small">
                <div class="col-md-3"><select name="status" class="form-select form-select-sm">@foreach (['pendente' => 'Em aberto', 'vencida' => 'Vencidas', 'paga' => 'Pagas', 'cancelada' => 'Canceladas', 'todas' => 'Todas'] as $k => $v)<option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="col-md-3"><select name="tipo_id" class="form-select form-select-sm"><option value="">Todos os tipos</option>@foreach ($tipos as $t)<option value="{{ $t->id }}" @selected(request('tipo_id') == $t->id)>{{ $t->nome }}</option>@endforeach</select></div>
                <div class="col-md-2"><input type="month" name="competencia" value="{{ request('competencia') }}" class="form-control form-control-sm"></div>
                <div class="col-md-3"><input name="busca" value="{{ request('busca') }}" class="form-control form-control-sm" placeholder="Nome, CPF ou número"></div>
                <div class="col-md-1"><button class="btn btn-sm btn-primary w-100">Filtrar</button></div>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 small">
                <thead class="table-light"><tr><th>Número</th><th>Associado</th><th>Descrição</th><th class="text-end">Valor</th><th>Vencimento</th><th>Situação</th></tr></thead>
                <tbody>
                    @forelse ($cobrancas as $c)
                        <tr>
                            <td><a href="{{ route('cobrancas.show', $c) }}">{{ $c->numero }}</a></td>
                            <td>{{ $c->associado?->nome }}</td>
                            <td>{{ $c->descricao }} @if ($c->erro_provedor)<i class="bi bi-exclamation-triangle text-danger" title="{{ $c->erro_provedor }}"></i>@endif</td>
                            <td class="text-end">R$ {{ number_format($c->valor, 2, ',', '.') }}</td>
                            <td>{{ $c->vencimento->format('d/m/Y') }}</td>
                            <td><span class="badge bg-{{ $c->cor() }}">{{ $c->situacao() }}</span> @if ($c->pago_em)<span class="text-muted">{{ $c->pago_em->format('d/m/Y') }}</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-3">Nenhuma cobrança aqui.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-2">{{ $cobrancas->links() }}</div>
@endsection
