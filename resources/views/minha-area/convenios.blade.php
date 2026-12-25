@extends('layouts.main')

@section('title', 'ASPRA-RN - Convênios')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4" style="max-width: 1000px">
        @include('minha-area._topo', ['titulo' => 'Convênios'])
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
        <p class="text-muted">Escolha o serviço e peça a guia. Na empresa, mostre o código da guia (no celular ou impresso). A empresa só vê a guia, nada mais do seu cadastro.</p>
        @forelse ($empresas as $e)
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-primary text-white"><strong>{{ $e->nome }}</strong>@if ($e->tipo_convenio) <span class="small">· {{ $e->tipo_convenio }}</span>@endif
                    @if ($e->descricao_publica)<div class="small">{{ $e->descricao_publica }}</div>@endif
                    <div class="small">@if ($e->endereco)<i class="bi bi-geo-alt"></i> {{ $e->endereco }} @endif @if ($e->telefone)· <i class="bi bi-telephone"></i> {{ $e->telefone }}@endif</div></div>
                <ul class="list-group list-group-flush">
                    @foreach ($e->servicosConvenio as $s)
                        <li class="list-group-item">
                            <div class="d-flex flex-wrap justify-content-between gap-2">
                                <div><div class="fw-semibold">{{ $s->nome }}</div><div class="small text-muted">{{ $s->descricao }}</div>
                                    <div class="small">@if ($s->valor_associado !== null) Você paga <strong>R$ {{ number_format($s->valor_associado, 2, ',', '.') }}</strong>@else <strong>Sem custo pelo convênio</strong>@endif
                                        @if ($s->valor_tabela) <span class="text-muted">(preço normal R$ {{ number_format($s->valor_tabela, 2, ',', '.') }})</span>@endif
                                        @if ($s->exige_autorizacao) · <span class="text-muted">a ASPRA autoriza</span>@endif</div></div>
                                @if ($direito[$s->id])
                                    <div class="small text-muted align-self-center" style="max-width: 320px"><i class="bi bi-info-circle"></i> {{ $direito[$s->id] }}</div>
                                @else
                                    <form method="POST" action="{{ route('minha-area.convenios.pedir', $s) }}" class="d-flex flex-wrap gap-1 align-items-center">@csrf
                                        <select name="para" class="form-select form-select-sm w-auto" onchange="this.form.querySelector('.dep').classList.toggle('d-none', this.value !== 'dependente')"><option value="titular">Para mim</option>@if ($s->dependentes)<option value="dependente">Para um dependente</option>@endif</select>
                                        <span class="dep d-none d-flex gap-1"><input name="dependente" class="form-control form-control-sm" placeholder="Nome do dependente" maxlength="150"><input name="parentesco" class="form-control form-control-sm" placeholder="Parentesco" maxlength="60" style="width: 110px"></span>
                                        <button class="btn btn-sm btn-success">Pedir guia</button>
                                    </form>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @empty
            <div class="alert alert-light border">Os convênios aparecem aqui assim que a ASPRA cadastrar.</div>
        @endforelse
        <h5 class="mt-4">Minhas guias</h5>
        <ul class="list-group shadow-sm">
            @forelse ($guias as $g)
                <a href="{{ route('minha-area.guia', $g) }}" class="list-group-item list-group-item-action d-flex justify-content-between">
                    <span><strong>{{ $g->codigo }}</strong> · {{ $g->servico?->nome }} – {{ $g->empresa?->nome }} <span class="text-muted small">({{ $g->beneficiario }})</span></span>
                    <span class="badge bg-{{ $g->valida() ? 'success' : ($g->status === 'pendente' ? 'warning text-dark' : 'secondary') }}">{{ $g->situacao() }}</span></a>
            @empty<li class="list-group-item text-muted small">Nenhuma guia ainda.</li>@endforelse
        </ul>
    </div>
@endsection
