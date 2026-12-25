@extends('layouts.main')

@section('title', 'ASPRA-RN - Cadastros do sistema')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <h3 class="mb-1">Cadastros do sistema</h3>
        <p class="text-muted small">Aqui a própria ASPRA altera as listas e os cadastros do sistema, sem precisar mexer em programação. Toda alteração fica na auditoria.</p>

        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        {{-- Onde mais se configura --}}
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-primary text-white"><strong>Onde mais se configura pelas telas</strong></div>
            <div class="list-group list-group-flush small">
                <a class="list-group-item list-group-item-action" href="{{ route('protocolo.config') }}"><strong>Protocolo</strong> – setores, pessoas × setores, tipos de processo, campos a mais por tipo, tipos de documento e modelos, funções (sindicância, comissões) e quem publica para os associados</a>
                <a class="list-group-item list-group-item-action" href="{{ route('atendimento.config') }}"><strong>Atendimento WhatsApp</strong> – números, setores, horários e mensagens do robô</a>
                @hasanyrole('presidente|admin')
                    <a class="list-group-item list-group-item-action" href="{{ route('juridico.tipos.index') }}"><strong>Jurídico</strong> – tipos de caso, perguntas da triagem, documentos exigidos e OAB da equipe</a>
                @endhasanyrole
                <a class="list-group-item list-group-item-action" href="{{ route('diretoria.funcoes.index') }}"><strong>Diretorias</strong> – cargos (funções) e membros com mandato</a>
                <a class="list-group-item list-group-item-action" href="{{ route('configuracoes.index') }}"><strong>Configurações</strong> – situações (etiquetas) dos associados, regionais e demais itens</a>
                <a class="list-group-item list-group-item-action" href="{{ route('usuarios.index') }}"><strong>Controle de Acesso</strong> – usuários, perfis, regionais e novos usuários da equipe</a>
                <a class="list-group-item list-group-item-action" href="{{ route('aprovacoes.index') }}"><strong>Autorizações</strong> – delegação de poderes por tipo de ação</a>
            </div>
        </div>

        {{-- Listas editáveis --}}
        <div class="row g-4">
            @foreach ($catalogo as $lista => [$titulo, $explica, $aceitaNovas])
                <div class="col-lg-6" id="{{ $lista }}">
                    <form method="POST" action="{{ route('cadastros.salvar', $lista) }}" class="card shadow-sm h-100">
                        @csrf
                        <div class="card-header"><strong>{{ $titulo }}</strong><div class="small text-muted">{{ $explica }}</div></div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 small">
                                <thead class="table-light"><tr><th>Nome</th><th style="width:80px">Ordem</th>@if ($lista === 'categoria_associado')<th>Vota</th>@endif<th>Ativa</th></tr></thead>
                                <tbody>
                                    @foreach ($linhas->get($lista, collect()) as $l)
                                        @php $extra = $l->extra ? (json_decode($l->extra, true) ?: []) : []; @endphp
                                        <tr>
                                            <td><input name="itens[{{ $l->id }}][rotulo]" class="form-control form-control-sm" value="{{ $l->rotulo }}" required maxlength="150">
                                                @if ($l->fixo)<span class="text-muted" title="O sistema usa esta opção: pode mudar o nome, não desativar"><i class="bi bi-lock"></i> usada pelo sistema</span>@endif</td>
                                            <td><input type="number" name="itens[{{ $l->id }}][ordem]" class="form-control form-control-sm" value="{{ $l->ordem }}" min="0"></td>
                                            @if ($lista === 'categoria_associado')
                                                <td class="text-center"><input type="hidden" name="itens[{{ $l->id }}][vota]" value="0"><input type="checkbox" name="itens[{{ $l->id }}][vota]" value="1" @checked(!empty($extra['vota']))></td>
                                            @endif
                                            <td class="text-center"><input type="hidden" name="itens[{{ $l->id }}][ativo]" value="0">
                                                <input type="checkbox" name="itens[{{ $l->id }}][ativo]" value="1" @checked($l->ativo) @disabled($l->fixo)>
                                                @if ($l->fixo)<input type="hidden" name="itens[{{ $l->id }}][ativo]" value="1">@endif</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer d-flex gap-2">
                            @if ($aceitaNovas)
                                <input name="novo" class="form-control form-control-sm" maxlength="150" placeholder="Nova opção (opcional)">
                            @endif
                            <button class="btn btn-sm btn-primary text-nowrap ms-auto">Salvar lista</button>
                        </div>
                    </form>
                </div>
            @endforeach
        </div>
        <p class="small text-muted mt-3">Opção desativada deixa de aparecer nas telas, mas o que já foi gravado com ela continua aparecendo com o nome dela.</p>
    </div>
@endsection
