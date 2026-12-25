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
                <a class="list-group-item list-group-item-action" href="{{ route('jogos.perguntas') }}"><strong>Jogos da Minha Página</strong> – perguntas do quiz dos adultos e das crianças</a>
                <a class="list-group-item list-group-item-action" href="#documentos"><strong>Documentos do associado</strong> – quais declarações o associado baixa, quais precisam de autorização e quem autoriza (logo abaixo)</a>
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

        {{-- Declarações que o associado baixa pela Minha Página --}}
        <form method="POST" action="{{ route('cadastros.documentos') }}" class="card shadow-sm mt-4" id="documentos">
            @csrf
            <div class="card-header bg-primary text-white"><strong>Documentos que o associado baixa (Minha Página → Meus documentos)</strong>
                <div class="small">Marque quais aparecem para o associado e quais só saem com autorização. A Presidência sempre autoriza; escolha também o diretor responsável (pelo cargo, segue o mandato) ou uma pessoa. Os pedidos chegam em "Pedidos de documentos".</div></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 small">
                    <thead class="table-light"><tr><th style="min-width:300px">Documento</th><th>Disponível</th><th>Só com autorização</th><th>Diretor responsável (cargo)</th><th>ou pessoa</th><th style="width:90px">Prazo p/ baixar (dias)</th><th style="width:75px">Ordem</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($documentos as $d)
                            <tr>
                                <td><input name="docs[{{ $d->id }}][nome]" class="form-control form-control-sm" value="{{ $d->nome }}" required maxlength="150">
                                    <input name="docs[{{ $d->id }}][descricao]" class="form-control form-control-sm mt-1" value="{{ $d->descricao }}" maxlength="300" placeholder="Explicação para o associado (opcional)"></td>
                                <td class="text-center"><input type="hidden" name="docs[{{ $d->id }}][disponivel]" value="0"><input type="checkbox" name="docs[{{ $d->id }}][disponivel]" value="1" @checked($d->disponivel)></td>
                                <td class="text-center"><input type="hidden" name="docs[{{ $d->id }}][exige_autorizacao]" value="0"><input type="checkbox" name="docs[{{ $d->id }}][exige_autorizacao]" value="1" @checked($d->exige_autorizacao)></td>
                                <td><select name="docs[{{ $d->id }}][diretoria_funcao_id]" class="form-select form-select-sm"><option value="">Só a Presidência</option>
                                    @foreach ($cargosDiretoria as $c)<option value="{{ $c->id }}" @selected($d->diretoria_funcao_id == $c->id)>{{ $c->nome }}</option>@endforeach</select></td>
                                <td><select name="docs[{{ $d->id }}][responsavel_user_id]" class="form-select form-select-sm"><option value="">—</option>
                                    @foreach ($pessoasEquipe as $u)<option value="{{ $u->id }}" @selected($d->responsavel_user_id == $u->id)>{{ $u->name }}</option>@endforeach</select></td>
                                <td><input type="number" name="docs[{{ $d->id }}][validade_dias]" class="form-control form-control-sm" value="{{ $d->validade_dias }}" min="1" max="365"></td>
                                <td><input type="number" name="docs[{{ $d->id }}][ordem]" class="form-control form-control-sm" value="{{ $d->ordem }}" min="0"></td>
                                <td class="text-nowrap">
                                    <a href="{{ route('cadastros.documentos.modelo', $d) }}" class="btn btn-sm btn-outline-primary" title="Escrever ou alterar o texto"><i class="bi bi-pencil-square"></i> Texto</a>
                                    <button type="submit" form="excluir-doc-{{ $d->id }}" class="btn btn-sm btn-outline-danger" title="Excluir"><i class="bi bi-trash"></i></button>
                                    @if ($d->do_sistema && !$d->modelo)<div class="text-muted" style="font-size:.75rem">tela original</div>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer d-flex justify-content-between">
                <a href="{{ route('cadastros.documentos.novo') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-circle"></i> Novo documento</a>
                <button class="btn btn-sm btn-primary">Salvar documentos</button>
            </div>
        </form>
        {{-- Formulários de exclusão fora da tabela (não dá para ter formulário dentro de formulário) --}}
        @foreach ($documentos as $d)
            <form method="POST" action="{{ route('cadastros.documentos.excluir', $d) }}" id="excluir-doc-{{ $d->id }}" class="d-none"
                onsubmit="return confirm('Excluir o documento &quot;{{ addslashes($d->nome) }}&quot;? Se já foi pedido por associados, ele não é apagado.')">@csrf @method('DELETE')</form>
        @endforeach
        <p class="small text-muted mt-3">Opção desativada deixa de aparecer nas telas, mas o que já foi gravado com ela continua aparecendo com o nome dela.</p>
    </div>
@endsection
