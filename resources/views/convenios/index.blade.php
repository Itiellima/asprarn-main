@extends('layouts.main')

@section('title', 'ASPRA-RN - Convênios')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4">
        <h3 class="mb-1">Convênios</h3>
        <p class="text-muted small">Serviços das empresas conveniadas e quem tem direito (por categoria de associado e por plano). O associado pede a guia na Minha Página; a empresa entra com login próprio só para conferir e confirmar as guias dela. As empresas são cadastradas em <a href="{{ route('empresas.index') }}">Empresas</a>.</p>
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if (session('linkAcesso'))<div class="alert alert-warning small">Link para criar a senha (vale 60 minutos; também foi por e-mail): <input class="form-control form-control-sm mt-1" readonly value="{{ session('linkAcesso') }}"></div>@endif
        @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        <div class="card shadow-sm mb-4">
            <div class="card-header bg-primary text-white"><strong>Guias aguardando autorização ({{ $pendentes->count() }})</strong></div>
            <ul class="list-group list-group-flush small">
                @forelse ($pendentes as $g)
                    <li class="list-group-item d-flex flex-wrap justify-content-between gap-2 align-items-center">
                        <div><strong>{{ $g->codigo }}</strong> · {{ $g->servico?->nome }} – {{ $g->empresa?->nome }}<div class="text-muted">{{ $g->associado?->nome }}{{ $g->parentesco ? ' → ' . $g->beneficiario . ' (' . $g->parentesco . ')' : '' }} · {{ $g->created_at->format('d/m/Y H:i') }}</div></div>
                        <form method="POST" action="{{ route('convenios.guias.decidir', $g) }}" class="d-flex gap-1">@csrf
                            <input name="motivo" class="form-control form-control-sm" placeholder="Motivo (obrigatório ao negar)" maxlength="300">
                            <button name="decisao" value="autorizar" class="btn btn-sm btn-success">Autorizar</button><button name="decisao" value="negar" class="btn btn-sm btn-outline-danger">Negar</button></form>
                    </li>
                @empty<li class="list-group-item text-muted">Nenhuma guia aguardando.</li>@endforelse
            </ul>
        </div>

        @forelse ($empresas as $e)
            <div class="card shadow-sm mb-3">
                <div class="card-header d-flex flex-wrap justify-content-between gap-2 align-items-center">
                    <div><strong>{{ $e->nome }}</strong> <span class="small text-muted">{{ $e->tipo_convenio }} · {{ ($mes[$e->id] ?? collect())->count() }} atendimento(s) confirmado(s) neste mês</span></div>
                    <form method="POST" action="{{ route('convenios.empresas.update', $e) }}" class="d-flex gap-1 small">@csrf @method('PUT')
                        <input name="descricao_publica" value="{{ $e->descricao_publica }}" class="form-control form-control-sm" placeholder="O que o associado vê sobre a empresa" maxlength="500" style="min-width: 280px">
                        <label class="text-nowrap align-self-center"><input type="hidden" name="convenio_ativo" value="0"><input type="checkbox" name="convenio_ativo" value="1" @checked($e->convenio_ativo)> ativo</label>
                        <button class="btn btn-sm btn-outline-primary">Salvar</button></form>
                </div>
                <div class="card-body small">
                    @foreach ($e->servicosConvenio->concat([new \App\Models\ConvenioServico(['empresa_id' => $e->id, 'dependentes' => true, 'exige_em_dia' => true, 'validade_dias' => 30, 'ativo' => true])]) as $s)
                        <form method="POST" action="{{ $s->exists ? route('convenios.servicos.update', $s) : route('convenios.servicos.store') }}" class="row g-2 border-bottom pb-2 mb-2 align-items-end">@csrf @if ($s->exists) @method('PUT') @endif
                            <input type="hidden" name="empresa_id" value="{{ $e->id }}">
                            <div class="col-md-3"><label class="form-label">{{ $s->exists ? 'Serviço' : 'Novo serviço' }}</label><input name="nome" class="form-control form-control-sm" value="{{ $s->nome }}" required maxlength="150" placeholder="Ex.: Consulta clínica geral"></div>
                            <div class="col-md-2"><label class="form-label">Preço normal</label><input name="valor_tabela" type="number" step="0.01" min="0" class="form-control form-control-sm" value="{{ $s->valor_tabela }}"></div>
                            <div class="col-md-2"><label class="form-label">Associado paga</label><input name="valor_associado" type="number" step="0.01" min="0" class="form-control form-control-sm" value="{{ $s->valor_associado }}" placeholder="vazio = sem custo"></div>
                            <div class="col-md-2"><label class="form-label">Limite por mês</label><input name="limite_mes" type="number" min="1" class="form-control form-control-sm" value="{{ $s->limite_mes }}" placeholder="sem limite"></div>
                            <div class="col-md-1"><label class="form-label">Validade</label><input name="validade_dias" type="number" min="1" class="form-control form-control-sm" value="{{ $s->validade_dias }}"></div>
                            <div class="col-md-2"><label class="form-label">Planos (vazio = todos)</label><select name="planos[]" multiple size="2" class="form-select form-select-sm">@foreach ($planos as $p)<option value="{{ $p->id }}" @selected(in_array($p->id, $s->planos ?? []))>{{ $p->nome }}</option>@endforeach</select></div>
                            <div class="col-md-5"><input name="descricao" class="form-control form-control-sm" value="{{ $s->descricao }}" placeholder="Descrição para o associado" maxlength="500"></div>
                            <div class="col-md-7">Categorias (nenhuma marcada = todas):
                                @foreach ($categorias as $k => $v)<label class="me-2"><input type="checkbox" name="categorias[]" value="{{ $k }}" @checked(in_array($k, $s->categorias ?? []))> {{ $v }}</label>@endforeach
                                <br><label class="me-2"><input type="hidden" name="dependentes" value="0"><input type="checkbox" name="dependentes" value="1" @checked($s->dependentes)> vale para dependentes</label>
                                <label class="me-2"><input type="hidden" name="exige_autorizacao" value="0"><input type="checkbox" name="exige_autorizacao" value="1" @checked($s->exige_autorizacao)> a ASPRA autoriza cada guia</label>
                                <label class="me-2"><input type="hidden" name="exige_em_dia" value="0"><input type="checkbox" name="exige_em_dia" value="1" @checked($s->exige_em_dia)> só em dia com a mensalidade</label>
                                <label class="me-2"><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" @checked($s->ativo)> ativo</label>
                                <button class="btn btn-sm btn-outline-primary">{{ $s->exists ? 'Salvar' : 'Criar' }}</button></div>
                        </form>
                    @endforeach
                    <div class="mt-2"><strong>Acesso da empresa</strong> <span class="text-muted">(confere o código da guia ou o CPF e confirma o atendimento; não vê mais nada)</span>
                        <ul class="mb-1">@foreach ($e->usuarios as $u)<li>{{ $u->name }} – {{ $u->email }} <form method="POST" action="{{ route('convenios.acessos.revogar', $u) }}" class="d-inline">@csrf<button class="btn btn-link btn-sm text-danger p-0">retirar acesso</button></form></li>@endforeach</ul>
                        <form method="POST" action="{{ route('convenios.empresas.acesso', $e) }}" class="d-flex gap-1">@csrf<input name="nome" class="form-control form-control-sm" placeholder="Nome de quem vai usar" required maxlength="120"><input name="email" type="email" class="form-control form-control-sm" placeholder="E-mail" required><button class="btn btn-sm btn-primary text-nowrap">Criar acesso</button></form></div>
                </div>
            </div>
        @empty
            <div class="alert alert-light border">Cadastre a empresa conveniada (ex.: Clínica MULTIFAM) em <a href="{{ route('empresas.create') }}">Empresas → Nova</a> e volte aqui para os serviços.</div>
        @endforelse
    </div>
@endsection
