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
                                                aria-label="{{ $pessoa->name }} no setor {{ $u->sigla }}" @checked($pessoa->unidadesProtocolo->contains('id', $u->id))
                                                @if ($pessoa->unidadesProtocolo->firstWhere('id', $u->id)?->pivot?->por_cargo) disabled title="Pelo cargo na Diretoria: sai sozinho quando o mandato acabar" @endif>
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
        <div class="alert alert-info small"><i class="bi bi-shield-lock"></i> <strong>Níveis de acesso:</strong> cada pessoa vê só os documentos dos setores dela; só o Presidente Executivo e o Presidente do Conselho Deliberativo veem todos. Ligue cada setor aos cargos da Diretoria: quem ocupa o cargo (mandato em vigor) entra no setor sozinho e sai quando o mandato acaba. Funcionários e assessores sem cargo se marcam no quadro "Pessoas × Setores".</div>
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
                            <div class="row g-2 mb-2">
                                <div class="col-5"><select name="tipo" class="form-select form-select-sm">@foreach (\App\Models\ProtocoloUnidade::TIPOS as $k => $v)<option value="{{ $k }}" @selected(($u->tipo ?? 'setor') === $k)>{{ $v }}</option>@endforeach</select></div>
                                <div class="col-7"><select name="cargos[]" multiple size="2" class="form-select form-select-sm" title="Cargos da Diretoria que dão acesso a este setor (Ctrl para marcar mais de um)">
                                    @foreach ($cargosDiretoria as $f)<option value="{{ $f->id }}" @selected(in_array($f->id, $u->cargos ?? []))>{{ $f->nome }}</option>@endforeach
                                </select></div>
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

        <h5 class="mt-5" id="tipos-documento">Tipos de documento</h5>
        <p class="small text-muted">Os <strong>escritos no sistema</strong> aparecem em "Incluir documento" e começam pelo modelo. No modelo, estes campos são preenchidos sozinhos:
            [NUMERO_PROCESSO], [INTERESSADO], [ASSUNTO], [SETOR], [USUARIO], [DATA], [DATA_EXTENSO] e [ANO].
            Os de <strong>arquivo juntado</strong> aparecem ao juntar PDF ou imagem. Tipo desativado não aparece mais, mas os documentos já feitos continuam.</p>
        <div class="card shadow-sm">
            <div class="list-group list-group-flush small">
                @foreach ($tiposDocumento as $td)
                    <details class="list-group-item">
                        <summary class="d-flex justify-content-between align-items-center gap-2" style="cursor:pointer">
                            <span>{{ $td->nome }} <span class="text-muted">· {{ \App\Models\ProtocoloTipoDocumento::GRUPOS[$td->grupo] ?? $td->grupo }}</span>
                                @if ($td->publicavel)<i class="bi bi-megaphone text-primary" title="Costuma ser publicado para os associados"></i>@endif</span>
                            @unless ($td->ativo)<span class="badge bg-secondary">desativado</span>@endunless
                        </summary>
                        <form action="{{ route('protocolo.config.tipodoc.update', $td) }}" method="POST" class="row g-2 mt-2">
                            @csrf @method('PUT')
                            <div class="col-md-6"><label class="form-label small">Nome</label><input name="nome" class="form-control form-control-sm" value="{{ $td->nome }}" required maxlength="80"></div>
                            <div class="col-md-2"><label class="form-label small">Ordem</label><input type="number" name="ordem" class="form-control form-control-sm" value="{{ $td->ordem }}" min="0"></div>
                            <div class="col-md-4 d-flex align-items-end gap-3">
                                <label><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" @checked($td->ativo)> Ativo</label>
                                @if ($td->grupo === 'interno')<label><input type="hidden" name="publicavel" value="0"><input type="checkbox" name="publicavel" value="1" @checked($td->publicavel)> Para publicar</label>@endif
                            </div>
                            @if ($td->grupo === 'interno')
                                <div class="col-12"><label class="form-label small">Modelo (HTML simples: &lt;p&gt;, &lt;strong&gt;, &lt;ol&gt;...)</label>
                                    <textarea name="modelo" rows="5" class="form-control form-control-sm font-monospace">{{ $td->modelo }}</textarea></div>
                            @endif
                            <div class="col-12 text-end"><button class="btn btn-sm btn-outline-primary">Salvar</button></div>
                        </form>
                    </details>
                @endforeach
            </div>
            <div class="card-body border-top">
                <form action="{{ route('protocolo.config.tipodoc.store') }}" method="POST" class="row g-2 small">
                    @csrf
                    <div class="col-12"><strong>Novo tipo de documento</strong></div>
                    <div class="col-md-5"><input name="nome" class="form-control form-control-sm" required maxlength="80" placeholder="Ex.: Termo de adesão"></div>
                    <div class="col-md-4"><select name="grupo" class="form-select form-select-sm">
                        @foreach (\App\Models\ProtocoloTipoDocumento::GRUPOS as $g => $rotulo)<option value="{{ $g }}">{{ $rotulo }}</option>@endforeach
                    </select></div>
                    <div class="col-md-3 d-flex align-items-center"><label><input type="checkbox" name="publicavel" value="1"> Para publicar aos associados</label></div>
                    <div class="col-12"><textarea name="modelo" rows="3" class="form-control form-control-sm font-monospace" placeholder="Modelo do texto (opcional), ex.: <p>Processo nº [NUMERO_PROCESSO]</p><p>...</p>"></textarea></div>
                    <div class="col-12 text-end"><button class="btn btn-sm btn-primary">Criar tipo</button></div>
                </form>
            </div>
        </div>

        {{-- Quem publica para os associados --}}
        <h5 class="mt-5" id="publicadores">Quem publica para os associados</h5>
        <p class="small text-muted">A Presidência publica sempre. Aqui se dá a permissão a mais gente: por <strong>cargo da Diretoria</strong> (vale para quem estiver no mandato, em Diretorias)
            ou por <strong>pessoa</strong>. Sem tipo marcado, publica qualquer tipo de documento (ex.: Diretor de Comunicação Social); com tipos marcados, só esses (ex.: Diretor Social → Convênio).</p>
        <div class="card shadow-sm">
            <ul class="list-group list-group-flush small">
                @forelse ($publicadores as $pb)
                    <li class="list-group-item">
                        <form action="{{ route('protocolo.config.publicador.update', $pb) }}" method="POST" class="row g-2 align-items-center">
                            @csrf @method('PUT')
                            <div class="col-md-3"><strong>{{ $pb->funcao?->nome ?? $pb->usuario?->name }}</strong><div class="text-muted">{{ $pb->funcao ? 'cargo da Diretoria' : 'pessoa' }}</div></div>
                            <div class="col-md-6"><select name="tipos[]" multiple class="form-select form-select-sm" size="3" title="Ctrl+clique para marcar vários; nenhum = qualquer tipo">
                                @foreach ($tiposDocumento->where('grupo', 'interno') as $td)<option value="{{ $td->chave }}" @selected(in_array($td->chave, $pb->tipos ?? [], true))>{{ $td->nome }}</option>@endforeach
                            </select><div class="text-muted">{{ $pb->descricaoTipos() }}</div></div>
                            <div class="col-md-2"><label><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" @checked($pb->ativo)> Ativo</label></div>
                            <div class="col-md-1"><button class="btn btn-sm btn-outline-primary">Salvar</button></div>
                        </form>
                    </li>
                @empty
                    <li class="list-group-item text-muted">Só a Presidência publica, por enquanto.</li>
                @endforelse
            </ul>
            <div class="card-body border-top">
                <form action="{{ route('protocolo.config.publicador.store') }}" method="POST" class="row g-2 small align-items-end">
                    @csrf
                    <div class="col-md-4"><label class="form-label small">Cargo ou pessoa</label>
                        <select name="quem" class="form-select form-select-sm" required>
                            <option value="">Escolha…</option>
                            <optgroup label="Cargos da Diretoria">@foreach ($cargosDiretoria as $cg)<option value="cargo:{{ $cg->id }}">{{ $cg->nome }}</option>@endforeach</optgroup>
                            <optgroup label="Pessoas">@foreach ($pessoasEquipe as $pe)<option value="pessoa:{{ $pe->id }}">{{ $pe->name }}</option>@endforeach</optgroup>
                        </select></div>
                    <div class="col-md-6"><label class="form-label small">Tipos que pode publicar (nenhum marcado = qualquer tipo)</label>
                        <select name="tipos[]" multiple class="form-select form-select-sm" size="3">
                            @foreach ($tiposDocumento->where('grupo', 'interno') as $td)<option value="{{ $td->chave }}">{{ $td->nome }}</option>@endforeach
                        </select></div>
                    <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Dar permissão</button></div>
                </form>
                @if ($cargosDiretoria->isEmpty())<div class="small text-warning mt-2">Nenhum cargo cadastrado em Diretorias → Funções ainda.</div>@endif
            </div>
        </div>

        {{-- Funções em processo --}}
        <h5 class="mt-5" id="funcoes">Funções em processo</h5>
        <p class="small text-muted">Usadas para designar pessoas num processo: presidente da sindicância, escrivão, relator, presidente e membros de comissões (regimento interno, reforma do Estatuto...).
            O designado vê o processo (mesmo sigiloso), inclui documentos, assina e dá ciência. Com <strong>"tramita"</strong>, também envia, sobrestá, pede ao interessado e conclui.</p>
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 small">
                    <thead class="table-light"><tr><th>Função</th><th>Tramita?</th><th>Ordem</th><th>Ativa</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($funcoes->push(null) as $fn)
                            <tr>
                                <form action="{{ $fn ? route('protocolo.config.funcao.update', $fn) : route('protocolo.config.funcao.store') }}" method="POST">
                                    @csrf @if ($fn) @method('PUT') @endif
                                    <td><input name="nome" class="form-control form-control-sm" value="{{ $fn?->nome }}" placeholder="Nova função (ex.: Vogal)" required maxlength="80"></td>
                                    <td class="text-center"><input type="hidden" name="pode_tramitar" value="0"><input type="checkbox" name="pode_tramitar" value="1" @checked($fn?->pode_tramitar)></td>
                                    <td style="width:90px"><input type="number" name="ordem" class="form-control form-control-sm" value="{{ $fn?->ordem ?? 100 }}" min="0"></td>
                                    <td class="text-center"><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" @checked($fn ? $fn->ativo : true)></td>
                                    <td><button class="btn btn-sm {{ $fn ? 'btn-outline-primary' : 'btn-primary' }}">{{ $fn ? 'Salvar' : 'Criar' }}</button></td>
                                </form>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Campos a mais por tipo de processo --}}
        <h5 class="mt-5" id="campos">Campos a mais por tipo de processo</h5>
        <p class="small text-muted">Informações próprias de cada tipo (ex.: em Sindicância, "Fato apurado" e "Data do fato"; em Pedido de auxílio, "Valor pedido").
            Aparecem ao abrir o processo e podem ser editadas depois. Marque "associado preenche" para aparecer no pedido feito pela área do associado.</p>
        <div class="card shadow-sm">
            <div class="list-group list-group-flush small">
                @foreach ($tipos->filter() as $tp)
                    @php $doTipo = $campos->get($tp->id, collect()); @endphp
                    <details class="list-group-item" @if ($doTipo->isNotEmpty()) open @endif>
                        <summary style="cursor:pointer"><strong>{{ $tp->nome }}</strong> <span class="text-muted">· {{ $doTipo->count() }} campo(s)</span></summary>
                        @foreach ($doTipo->push(null) as $cp)
                            <form action="{{ $cp ? route('protocolo.config.campo.update', $cp) : route('protocolo.config.campo.store') }}" method="POST" class="row g-2 align-items-center mt-1 {{ $cp ? '' : 'border-top pt-2' }}">
                                @csrf @if ($cp) @method('PUT') @else <input type="hidden" name="tipo_id" value="{{ $tp->id }}"> @endif
                                <div class="col-md-3"><input name="rotulo" class="form-control form-control-sm" value="{{ $cp?->rotulo }}" placeholder="{{ $cp ? '' : 'Novo campo (ex.: Nº do BO)' }}" required maxlength="120"></div>
                                <div class="col-md-2"><select name="formato" class="form-select form-select-sm">
                                    @foreach (\App\Models\ProtocoloTipoCampo::FORMATOS as $fk => $fr)<option value="{{ $fk }}" @selected(($cp?->formato ?? 'texto') === $fk)>{{ $fr }}</option>@endforeach
                                </select></div>
                                <div class="col-md-3"><textarea name="opcoes" rows="1" class="form-control form-control-sm" placeholder="Opções da lista (uma por linha)">{{ $cp?->opcoes }}</textarea></div>
                                <div class="col-md-3 d-flex flex-wrap gap-2">
                                    <label><input type="hidden" name="obrigatorio" value="0"><input type="checkbox" name="obrigatorio" value="1" @checked($cp?->obrigatorio)> obrigatório</label>
                                    <label><input type="hidden" name="associado_preenche" value="0"><input type="checkbox" name="associado_preenche" value="1" @checked($cp?->associado_preenche)> associado preenche</label>
                                    <label><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" @checked($cp ? $cp->ativo : true)> ativo</label>
                                </div>
                                <div class="col-md-1"><button class="btn btn-sm {{ $cp ? 'btn-outline-primary' : 'btn-primary' }} w-100">{{ $cp ? 'Salvar' : 'Criar' }}</button></div>
                            </form>
                        @endforeach
                    </details>
                @endforeach
            </div>
        </div>
    </div>
@endsection
