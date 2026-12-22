@extends('layouts.main')

@section('title', 'ASPRA-RN - Configurar protocolo')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <a href="{{ route('protocolo.index') }}" class="small"><i class="bi bi-arrow-left"></i> Protocolo</a>
        <h3 class="mt-2 mb-1">Configurar o protocolo</h3>
        <p class="text-muted small">Quem trabalha em cada setor, os setores e os tipos de processo. Quem não está em nenhum setor não tramita processos.</p>

        @php $perfisNomes = ['presidente' => 'Presidente', 'presidente_deliberativo' => 'Pres. Cons. Deliberativo', 'admin' => 'Admin', 'moderador' => 'Moderador', 'financeiro' => 'Financeiro', 'conselho_fiscal' => 'Conselho Fiscal']; @endphp

        <h5 class="mt-4">Pessoas × Setores</h5>
        <p class="text-muted small mb-2">
            Marque em que setores cada pessoa trabalha. Para ver quem está num setor, olhe a coluna; clique na sigla para marcar ou desmarcar a coluna inteira.
            Aparecem só as pessoas com perfil da equipe (quem consegue abrir o Protocolo). A pessoa precisa ter o perfil antes: troque em Usuários.
        </p>
        @if ($equipe->isEmpty())
            <div class="alert alert-warning small">Nenhum usuário com perfil da equipe (presidente, admin, moderador, financeiro ou conselho fiscal).</div>
        @else
            <form action="{{ route('protocolo.config.membros') }}" method="POST" class="card shadow-sm">
                @csrf @method('PUT')
                <div class="table-responsive" style="max-height: 70vh">
                    <table class="table table-sm table-hover align-middle mb-0 small" id="quadro-setores">
                        <thead class="table-light" style="position: sticky; top: 0; z-index: 2">
                            <tr>
                                <th style="position: sticky; left: 0; background: var(--bs-light); min-width: 220px">Pessoa</th>
                                @foreach ($unidades as $u)
                                    <th class="text-center {{ $u->ativa ? '' : 'opacity-50' }}" title="{{ $u->nome }}{{ $u->ativa ? '' : ' (inativo)' }}">
                                        <button type="button" class="btn btn-link btn-sm p-0 fw-semibold text-decoration-none" data-coluna="{{ $u->id }}">{{ $u->sigla }}</button>
                                        <div class="text-muted fw-normal" data-contagem="{{ $u->id }}">{{ $u->usuarios->count() }}</div>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($equipe as $pessoa)
                                @php $deEquipe = $pessoa->roles->pluck('name')->intersect(array_keys($perfisNomes)); @endphp
                                <tr>
                                    <td style="position: sticky; left: 0; background: var(--bs-body-bg)">
                                        <input type="hidden" name="pessoas[]" value="{{ $pessoa->id }}">
                                        {{ $pessoa->name }}
                                        <div class="text-muted">
                                            @forelse ($deEquipe as $perfil){{ $perfisNomes[$perfil] }}@if (!$loop->last), @endif
                                            @empty<span class="text-danger"><i class="bi bi-exclamation-triangle"></i> sem perfil da equipe: não abre o Protocolo</span>@endforelse
                                        </div>
                                    </td>
                                    @foreach ($unidades as $u)
                                        <td class="text-center {{ $u->ativa ? '' : 'opacity-50' }}">
                                            <input type="checkbox" class="form-check-input" name="membros[{{ $pessoa->id }}][]" value="{{ $u->id }}" data-setor="{{ $u->id }}"
                                                aria-label="{{ $pessoa->name }} no setor {{ $u->sigla }}" @checked($pessoa->unidadesProtocolo->contains('id', $u->id))>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-footer d-flex justify-content-between align-items-center">
                    <span class="text-muted small">Cada inclusão ou retirada fica registrada na auditoria.</span>
                    <button class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i> Salvar setores das pessoas</button>
                </div>
            </form>
            <script>
                // Clicar na sigla marca a coluna inteira (ou desmarca, se já estava toda marcada); a contagem acompanha
                document.querySelectorAll('#quadro-setores [data-coluna]').forEach(function (botao) {
                    botao.addEventListener('click', function () {
                        var caixas = document.querySelectorAll('#quadro-setores input[data-setor="' + botao.dataset.coluna + '"]');
                        var todas = Array.prototype.every.call(caixas, function (c) { return c.checked; });
                        caixas.forEach(function (c) { c.checked = !todas; });
                        contar(botao.dataset.coluna);
                    });
                });
                document.querySelectorAll('#quadro-setores input[data-setor]').forEach(function (c) {
                    c.addEventListener('change', function () { contar(c.dataset.setor); });
                });
                function contar(setor) {
                    var n = document.querySelectorAll('#quadro-setores input[data-setor="' + setor + '"]:checked').length;
                    document.querySelector('#quadro-setores [data-contagem="' + setor + '"]').textContent = n;
                }
            </script>
        @endif

        <h5 class="mt-5">Setores</h5>
        <div class="row g-3">
            @foreach ($unidades as $u)
                <div class="col-md-6 col-xl-4">
                    <form action="{{ route('protocolo.config.unidade.update', $u) }}" method="POST" class="card shadow-sm h-100 {{ $u->ativa ? '' : 'opacity-50' }}">
                        @csrf @method('PUT')
                        <div class="card-body small">
                            <div class="row g-2 mb-2">
                                <div class="col-4"><input name="sigla" class="form-control form-control-sm fw-semibold" value="{{ $u->sigla }}" required></div>
                                <div class="col-8"><input name="nome" class="form-control form-control-sm" value="{{ $u->nome }}" required></div>
                            </div>
                            <div class="text-muted">Pessoas do setor ({{ $u->usuarios->count() }})</div>
                            <div class="mb-2">
                                @forelse ($u->usuarios->sortBy('name') as $us)
                                    <span class="badge text-bg-light border fw-normal">{{ $us->name }}</span>
                                @empty
                                    <span class="text-danger"><i class="bi bi-exclamation-circle"></i> Ninguém: marque no quadro acima</span>
                                @endforelse
                            </div>
                            <select name="regional_id" class="form-select form-select-sm mb-2">
                                <option value="">Não é regional</option>
                                @foreach ($regionais as $r)<option value="{{ $r->id }}" @selected($u->regional_id === $r->id)>{{ $r->nome }}</option>@endforeach
                            </select>
                            <label class="d-block"><input type="checkbox" name="recebe_do_associado" value="1" @checked($u->recebe_do_associado)> Recebe os pedidos dos associados</label>
                            <label class="d-block"><input type="hidden" name="ativa" value="0"><input type="checkbox" name="ativa" value="1" @checked($u->ativa)> Ativo</label>
                        </div>
                        <div class="card-footer text-end"><button class="btn btn-sm btn-outline-primary">Salvar</button></div>
                    </form>
                </div>
            @endforeach
            <div class="col-md-6 col-xl-4">
                <form action="{{ route('protocolo.config.unidade.store') }}" method="POST" class="card shadow-sm h-100 border-dashed">
                    @csrf
                    <div class="card-body small">
                        <strong>Novo setor</strong>
                        <div class="row g-2 my-2">
                            <div class="col-4"><input name="sigla" class="form-control form-control-sm" placeholder="Sigla" required></div>
                            <div class="col-8"><input name="nome" class="form-control form-control-sm" placeholder="Nome" required></div>
                        </div>
                        <div class="form-text">Depois de criar, marque quem trabalha nele no quadro "Pessoas × Setores".</div>
                    </div>
                    <div class="card-footer text-end"><button class="btn btn-sm btn-primary">Criar setor</button></div>
                </form>
            </div>
        </div>

        <h5 class="mt-5">Tipos de processo</h5>
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 small">
                    <thead class="table-light"><tr><th>Nome</th><th>Prazo (dias)</th><th>Nível padrão</th><th>Setor inicial</th><th>Associado abre?</th><th>Ativo</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($tipos->push(null) as $t)
                            <tr>
                                <form action="{{ $t ? route('protocolo.config.tipo.update', $t) : route('protocolo.config.tipo.store') }}" method="POST">
                                    @csrf @if ($t) @method('PUT') @endif
                                    <td><input name="nome" class="form-control form-control-sm" value="{{ $t?->nome }}" placeholder="Novo tipo" required></td>
                                    <td style="width:90px"><input type="number" name="prazo_dias" class="form-control form-control-sm" value="{{ $t?->prazo_dias }}" min="1"></td>
                                    <td>
                                        <select name="nivel_acesso_padrao" class="form-select form-select-sm">
                                            @foreach (\App\Models\ProtocoloProcesso::NIVEIS as $chave => [$rotulo]) <option value="{{ $chave }}" @selected(($t?->nivel_acesso_padrao ?? 'restrito') === $chave)>{{ $rotulo }}</option> @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <select name="unidade_inicial_id" class="form-select form-select-sm">
                                            <option value="">—</option>
                                            @foreach ($unidades as $u) <option value="{{ $u->id }}" @selected($t?->unidade_inicial_id === $u->id)>{{ $u->sigla }}</option> @endforeach
                                        </select>
                                    </td>
                                    <td class="text-center"><input type="checkbox" name="associado_pode_abrir" value="1" @checked($t?->associado_pode_abrir)></td>
                                    <td class="text-center"><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" @checked($t ? $t->ativo : true)></td>
                                    <td><button class="btn btn-sm {{ $t ? 'btn-outline-primary' : 'btn-primary' }}">{{ $t ? 'Salvar' : 'Criar' }}</button></td>
                                </form>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <p class="small text-muted mt-2">"Setor inicial" é para onde vão os pedidos que o associado abre por aquele tipo. Sem setor inicial, vão para o setor que "recebe os pedidos dos associados".</p>
    </div>
@endsection
