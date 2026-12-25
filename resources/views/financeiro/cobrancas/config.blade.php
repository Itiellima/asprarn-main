@extends('financeiro.components.layout')

@section('financeiro-content-header')
    Cobranças – tipos, preços e integração bancária
@endsection

@section('financeiro-content')
    <a href="{{ route('cobrancas.index') }}" class="small">← Cobranças</a>
    @if (session('success'))<div class="alert alert-success mt-2">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger mt-2">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('cobrancas.config.salvar') }}" class="card mt-2">@csrf
        <div class="card-header bg-primary text-white"><strong>Como o associado paga</strong></div>
        <div class="card-body small">
            @foreach (\App\Models\CobrancaConfig::PROVEDORES as $k => [$nome, $explica])
                <div class="form-check mb-2"><input class="form-check-input" type="radio" name="provedor" value="{{ $k }}" id="prov_{{ $k }}" @checked($cfg->provedor === $k)>
                    <label class="form-check-label" for="prov_{{ $k }}"><strong>{{ $nome }}</strong><br><span class="text-muted">{{ $explica }}</span>
                        @if ($k === 'asaas')<br>Chave no servidor: {!! $temChaveAsaas ? '<span class="badge bg-success">configurada</span>' : '<span class="badge bg-secondary">não configurada</span>' !!}
                            · aviso de pagamento: {!! $temTokenAsaas ? '<span class="badge bg-success">configurado</span>' : '<span class="badge bg-secondary">não configurado</span>' !!}@endif
                        @if ($k === 'n8n')<br>n8n: {!! $temN8n ? '<span class="badge bg-success">configurado</span>' : '<span class="badge bg-secondary">não configurado</span>' !!}@endif
                    </label></div>
            @endforeach
            <div class="row g-2 mt-1">
                <div class="col-md-3"><label class="form-label">Ambiente do Asaas</label><select name="ambiente" class="form-select form-select-sm"><option value="sandbox" @selected($cfg->ambiente === 'sandbox')>Teste (sandbox)</option><option value="producao" @selected($cfg->ambiente === 'producao')>Produção</option></select></div>
                <div class="col-md-3"><label class="form-label">Conta onde as cobranças caem</label><select name="conta_bancaria_id" class="form-select form-select-sm"><option value="">—</option>@foreach ($contas as $c)<option value="{{ $c->id }}" @selected($cfg->conta_bancaria_id == $c->id)>{{ $c->nome }}</option>@endforeach</select></div>
                <div class="col-md-6 d-flex align-items-end"><div class="form-check"><input type="hidden" name="associado_ve" value="0"><input class="form-check-input" type="checkbox" name="associado_ve" value="1" id="ave" @checked($cfg->associado_ve)><label class="form-check-label" for="ave">Associado vê e paga as cobranças na Minha Página</label></div></div>
                <div class="col-md-4"><label class="form-label">Chave Pix da ASPRA</label><input name="pix_chave" class="form-control form-control-sm" value="{{ $cfg->pix_chave }}" maxlength="120" placeholder="CNPJ, e-mail, telefone ou chave aleatória"></div>
                <div class="col-md-4"><label class="form-label">Nome do recebedor (Pix)</label><input name="pix_recebedor" class="form-control form-control-sm" value="{{ $cfg->pix_recebedor }}" maxlength="60"></div>
                <div class="col-md-4"><label class="form-label">Cidade (Pix)</label><input name="pix_cidade" class="form-control form-control-sm" value="{{ $cfg->pix_cidade }}" maxlength="30"></div>
                <div class="col-md-6"><label class="form-label">Dados para transferência</label><textarea name="dados_transferencia" rows="3" class="form-control form-control-sm" placeholder="Banco, agência, conta, CNPJ, favorecido">{{ $cfg->dados_transferencia }}</textarea></div>
                <div class="col-md-6"><label class="form-label">Instruções que o associado vê</label><textarea name="instrucoes" rows="3" class="form-control form-control-sm">{{ $cfg->instrucoes }}</textarea></div>
            </div>
            <div class="text-muted mt-2">As chaves do Asaas e do n8n ficam só no servidor (arquivo .env), nunca aqui. O endereço do aviso de pagamento do Asaas é <code>{{ url('/api/cobrancas/asaas') }}</code>.</div>
        </div>
        <div class="card-footer text-end"><button class="btn btn-primary btn-sm">Salvar</button></div>
    </form>

    <div class="card mt-3">
        <div class="card-header"><strong>Tipos de cobrança e preços</strong> <span class="small text-muted">(mensalidade social, taxas, eventos… o preço novo vale para as próximas cobranças)</span></div>
        <div class="card-body small">
            @foreach ($tipos->concat([new \App\Models\CobrancaTipo(['ativo' => true, 'recorrencia' => 'unica', 'dia_vencimento' => 10, 'formas' => ['pix', 'boleto']])]) as $t)
                <form method="POST" action="{{ $t->exists ? route('cobrancas.tipos.update', $t) : route('cobrancas.tipos.store') }}" class="row g-2 align-items-end border-bottom pb-2 mb-2">@csrf @if ($t->exists) @method('PUT') @endif
                    <div class="col-md-3"><label class="form-label">{{ $t->exists ? 'Nome' : 'Novo tipo' }}</label><input name="nome" class="form-control form-control-sm" value="{{ $t->nome }}" required maxlength="120"></div>
                    <div class="col-md-2"><label class="form-label">Valor (R$)</label><input name="valor" type="number" step="0.01" min="0" class="form-control form-control-sm" value="{{ $t->valor ?? 0 }}" required></div>
                    <div class="col-md-2"><label class="form-label">Recorrência</label><select name="recorrencia" class="form-select form-select-sm"><option value="mensal" @selected($t->recorrencia === 'mensal')>Mensal</option><option value="unica" @selected($t->recorrencia === 'unica')>Única</option></select></div>
                    <div class="col-md-1"><label class="form-label">Vence dia</label><input name="dia_vencimento" type="number" min="1" max="28" class="form-control form-control-sm" value="{{ $t->dia_vencimento ?? 10 }}"></div>
                    <div class="col-md-2"><label class="form-label">Categoria (receita)</label><select name="categoria_id" class="form-select form-select-sm"><option value="">—</option>@foreach ($categorias as $c)<option value="{{ $c->id }}" @selected($t->categoria_id == $c->id)>{{ $c->nome }}</option>@endforeach</select></div>
                    <div class="col-md-1"><label class="form-label">Multa %</label><input name="multa_percentual" type="number" step="0.01" min="0" max="2" class="form-control form-control-sm" value="{{ $t->multa_percentual ?? 0 }}"></div>
                    <div class="col-md-1"><label class="form-label">Juros %/mês</label><input name="juros_mes_percentual" type="number" step="0.01" min="0" max="1" class="form-control form-control-sm" value="{{ $t->juros_mes_percentual ?? 0 }}"></div>
                    <div class="col-md-6"><input name="descricao" class="form-control form-control-sm" value="{{ $t->descricao }}" placeholder="Descrição" maxlength="300"></div>
                    <div class="col-md-6">
                        @foreach (\App\Models\CobrancaTipo::FORMAS as $f => $nf)<label class="me-2"><input type="checkbox" name="formas[]" value="{{ $f }}" @checked($t->aceita($f))> {{ $nf }}</label>@endforeach
                        <label class="me-2"><input type="hidden" name="gera_mensalidade" value="0"><input type="checkbox" name="gera_mensalidade" value="1" @checked($t->gera_mensalidade)> conta como mensalidade</label>
                        <label class="me-2"><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" @checked($t->ativo)> ativo</label>
                        <button class="btn btn-sm btn-outline-primary">{{ $t->exists ? 'Salvar' : 'Criar' }}</button>
                    </div>
                </form>
            @endforeach
        </div>
    </div>
@endsection
