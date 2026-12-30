@extends('layouts.main')

@section('title', 'AspraRN - Usuários')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    @php
        $totalAdmins = $roles->firstWhere('name', 'admin')?->users_count ?? 0;
        $filtro = fn ($valor) => route('usuarios.index', array_filter(['search' => $search, 'perfil' => $valor]));
    @endphp

    <div class="container mt-4 mb-5">

        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Controle de Acesso</h5>
                <small>{{ $totalUsuarios }} usuário(s)</small>
            </div>

            <div class="card-body">

                @if ($link = session('linkAcesso'))
                    <div class="alert alert-primary small">
                        <strong>Link para {{ $link['nome'] }} criar a senha</strong> (vale 60 minutos). Foi enviado para {{ $link['email'] }}.
                        Se o e-mail não chegar, copie e mande pelo WhatsApp. Este link aparece só agora.
                        <div class="input-group input-group-sm mt-2">
                            <input class="form-control" readonly value="{{ $link['url'] }}" id="linkAcesso">
                            <button class="btn btn-primary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('linkAcesso').value); this.textContent='Copiado!'">Copiar</button>
                        </div>
                    </div>
                @endif

                {{-- Pessoa da equipe que não é associado: só a Presidência cria --}}
                @hasanyrole('presidente|presidente_deliberativo')
                    <details class="card border-primary mb-4" @if ($errors->any() || old('email')) open @endif>
                        <summary class="card-header bg-primary text-white" style="cursor:pointer">
                            <i class="bi bi-person-plus me-1"></i> Novo usuário da equipe <small class="opacity-75">(advogado, estagiário, secretaria… que não é associado)</small>
                        </summary>
                        <form method="POST" action="{{ route('usuarios.criarEquipe') }}" class="card-body row g-2">
                            @csrf
                            {{-- O aviso aparece aqui, junto do botão (antes só aparecia no alto da página e passava despercebido) --}}
                            @if (session('warning') && old('email'))
                                <div class="col-12"><div class="alert alert-warning small py-2 mb-1">Senha confirmada, mas o usuário ainda não foi criado: confira os dados e clique em <strong>Criar usuário</strong> para concluir.</div></div>
                            @endif
                            @if ($errors->any())
                                <div class="col-12"><div class="alert alert-danger small py-2 mb-1">
                                    @foreach ($errors->all() as $erro)<div>{{ $erro }}</div>@endforeach
                                </div></div>
                            @endif
                            <div class="col-md-5"><label class="form-label small">Nome completo</label>
                                <input name="nome" class="form-control form-control-sm" required minlength="5" maxlength="255" value="{{ old('nome') }}"></div>
                            <div class="col-md-4"><label class="form-label small">E-mail (é o login)</label>
                                <input name="email" type="email" class="form-control form-control-sm" required value="{{ old('email') }}"></div>
                            <div class="col-md-3"><label class="form-label small">CPF <small class="text-muted">(se for associado, liga à ficha)</small></label>
                                <input name="cpf" class="form-control form-control-sm" maxlength="14" value="{{ old('cpf') }}"></div>
                            <div class="col-md-3"><label class="form-label small">Perfil</label>
                                <select name="perfil" class="form-select form-select-sm" required id="perfilEquipe"
                                    onchange="document.getElementById('camposAdvogado').hidden = this.value !== 'advogado'">
                                    @foreach (\App\Http\Controllers\Admin\Gestao\UsuariosController::PERFIS_EQUIPE as $valor => $rotulo)
                                        <option value="{{ $valor }}" @selected(old('perfil', 'advogado') === $valor)>{{ $rotulo }}</option>
                                    @endforeach
                                </select></div>
                            <div class="col-12 row g-2 m-0 p-0" id="camposAdvogado" @if (old('perfil', 'advogado') !== 'advogado') hidden @endif>
                                <div class="col-md-3"><label class="form-label small">OAB (número)</label>
                                    <input name="oab" class="form-control form-control-sm" maxlength="20" value="{{ old('oab') }}"></div>
                                <div class="col-md-1"><label class="form-label small">UF</label>
                                    <input name="oab_uf" class="form-control form-control-sm" maxlength="2" value="{{ old('oab_uf', 'RN') }}"></div>
                                <div class="col-md-3"><label class="form-label small">Telefone</label>
                                    <input name="telefone" class="form-control form-control-sm" maxlength="20" value="{{ old('telefone') }}"></div>
                                <div class="col-md-5 d-flex align-items-end"><div class="form-check">
                                    <input type="hidden" name="agenda" value="0">
                                    <input class="form-check-input" type="checkbox" name="agenda" value="1" id="agendaAdv" @checked(old('agenda', '1'))>
                                    <label class="form-check-label small" for="agendaAdv">Atende associados na agenda do Jurídico</label>
                                </div></div>
                            </div>
                            <div class="col-12 d-flex justify-content-between align-items-center">
                                <small class="text-muted">A pessoa recebe no e-mail um link para criar a própria senha. Advogado ativa a verificação em duas etapas no primeiro acesso. Fica registrado na auditoria.</small>
                                <button class="btn btn-sm btn-primary"><i class="bi bi-check-lg me-1"></i> Criar usuário</button>
                            </div>
                        </form>
                    </details>
                @endhasanyrole

                @if ($precisaAutorizacao)
                    <div class="alert alert-info small">
                        <i class="bi bi-shield-lock me-1"></i>
                        Mudanças de perfil e de regional e a exclusão de usuários vão para a
                        <a href="{{ route('aprovacoes.index') }}">autorização do presidente</a> antes de valer.
                    </div>
                @endif

                {{-- Totais por perfil: clicar filtra a lista --}}
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <a href="{{ $filtro(null) }}"
                        class="btn btn-sm {{ $perfil ? 'btn-outline-dark' : 'btn-dark' }}">
                        Todos <span class="badge bg-light text-dark ms-1">{{ $totalUsuarios }}</span>
                    </a>

                    @foreach ($roles as $role)
                        @php $cor = $perfis[$role->name]['cor'] ?? 'secondary'; @endphp
                        <a href="{{ $filtro($role->name) }}"
                            class="btn btn-sm {{ $perfil === $role->name ? "btn-{$cor}" : "btn-outline-{$cor}" }}"
                            title="{{ $perfis[$role->name]['descricao'] ?? '' }}">
                            {{ ucfirst($role->name) }}
                            <span class="badge bg-light text-dark ms-1">{{ $role->users_count }}</span>
                        </a>
                    @endforeach

                    @if ($semPerfil > 0)
                        <a href="{{ $filtro('sem-perfil') }}"
                            class="btn btn-sm {{ $perfil === 'sem-perfil' ? 'btn-secondary' : 'btn-outline-secondary' }}">
                            Sem perfil <span class="badge bg-light text-dark ms-1">{{ $semPerfil }}</span>
                        </a>
                    @endif
                </div>

                <form method="GET" action="{{ route('usuarios.index') }}" class="row g-2 mb-4">
                    @if ($perfil)
                        <input type="hidden" name="perfil" value="{{ $perfil }}">
                    @endif

                    <div class="col-md-8">
                        <input class="form-control" type="text" name="search" value="{{ $search ?? '' }}"
                            placeholder="Pesquisar por nome ou e-mail...">
                    </div>

                    <div class="col-6 col-md-2 d-grid">
                        <button class="btn btn-primary">
                            <i class="bi bi-search me-1"></i> Buscar
                        </button>
                    </div>

                    <div class="col-6 col-md-2 d-grid">
                        <a href="{{ route('usuarios.index') }}" class="btn btn-outline-secondary">
                            <i class="bi bi-x-lg me-1"></i> Limpar filtros
                        </a>
                    </div>
                </form>

                @if ($users->isEmpty())
                    <div class="alert alert-warning">
                        Nenhum usuário encontrado.
                    </div>
                @else
                    <div class="table-responsive">

                        <table class="table table-hover align-middle">

                            <thead class="table-dark">
                                <tr>
                                    <th>Usuário</th>
                                    <th>Associado</th>
                                    <th>Perfis</th>
                                    <th>Regional</th>
                                    <th class="text-end">Ações</th>
                                </tr>
                            </thead>

                            <tbody>

                                @foreach ($users as $user)
                                    @php
                                        $nomesPerfis = $user->roles->pluck('name');
                                        $principal = collect(array_keys($perfis))->first(fn ($p) => $nomesPerfis->contains($p));
                                        $ehVoceMesmo = $user->is(auth()->user());
                                        $ehUltimoAdmin = $nomesPerfis->contains('admin') && $totalAdmins === 1;
                                        // O perfil admin fica travado para o próprio usuário e para o último admin
                                        $travaAdmin = $nomesPerfis->contains('admin') && ($ehVoceMesmo || $ehUltimoAdmin);
                                    @endphp

                                    <tr>

                                        <td>
                                            <strong>{{ $user->name }}</strong>
                                            @if ($ehVoceMesmo)
                                                <span class="badge bg-primary ms-1">Você</span>
                                            @endif
                                            <div class="small text-muted">{{ $user->email }}</div>
                                            @if ($principal)
                                                <span class="badge bg-{{ $perfis[$principal]['cor'] }} mt-1">
                                                    {{ ucfirst($principal) }}
                                                </span>
                                            @else
                                                <span class="badge bg-light text-dark border mt-1">Sem perfil</span>
                                            @endif
                                        </td>

                                        <td>
                                            @if ($user->associado)
                                                {{ $user->associado->nome }}
                                                <div class="small text-muted">
                                                    CPF {{ \App\Helpers\CpfHelper::mascarar($user->associado->cpf) }}
                                                </div>
                                            @else
                                                <span class="text-muted small">Sem vínculo</span>
                                            @endif
                                        </td>

                                        <td>
                                            <form action="{{ route('usuarios.updateRole', $user->id) }}" method="POST">
                                                @csrf

                                                <div class="d-flex flex-wrap column-gap-3 row-gap-1">
                                                    @foreach ($roles as $role)
                                                        @php
                                                            $id = "role_{$user->id}_{$role->id}";
                                                            $travado = $role->name === 'admin' && $travaAdmin;
                                                        @endphp

                                                        <div class="form-check" title="{{ $perfis[$role->name]['descricao'] ?? '' }}">
                                                            <input class="form-check-input" type="checkbox"
                                                                id="{{ $id }}" name="roles[]" value="{{ $role->name }}"
                                                                @checked($nomesPerfis->contains($role->name))
                                                                @disabled($travado)>

                                                            {{-- Checkbox desabilitado não é enviado: mantém o admin --}}
                                                            @if ($travado)
                                                                <input type="hidden" name="roles[]" value="admin">
                                                            @endif

                                                            <label class="form-check-label" for="{{ $id }}">
                                                                {{ ucfirst($role->name) }}
                                                            </label>
                                                        </div>
                                                    @endforeach
                                                </div>

                                                <button type="submit" class="btn btn-sm btn-outline-primary mt-2">
                                                    <i class="bi bi-floppy me-1"></i> Salvar perfis
                                                </button>

                                                @if ($travaAdmin)
                                                    <div class="small text-muted mt-1">
                                                        {{ $ehVoceMesmo ? 'Você não pode remover o seu próprio perfil de admin.' : 'Único admin do sistema.' }}
                                                    </div>
                                                @endif
                                            </form>
                                        </td>

                                        <td>
                                            <form action="{{ route('usuarios.updateRegional', $user->id) }}" method="POST">
                                                @csrf
                                                <select name="regional_id" class="form-select form-select-sm" style="min-width: 150px">
                                                    <option value="">Todas (Sede)</option>
                                                    @foreach ($regionais as $regional)
                                                        <option value="{{ $regional->id }}" @selected($user->regional_id === $regional->id)>{{ $regional->nome }}</option>
                                                    @endforeach
                                                </select>
                                                <button type="submit" class="btn btn-sm btn-outline-primary mt-2">
                                                    <i class="bi bi-floppy me-1"></i> Salvar regional
                                                </button>
                                            </form>
                                            @if ($user->regional_id && !$user->regional?->matriz)
                                                <form action="{{ route('usuarios.updateRegionalCargo', $user->id) }}" method="POST" class="mt-3">
                                                    @csrf
                                                    <label class="small text-muted">Cargo na regional</label>
                                                    <input name="regional_cargo" value="{{ $user->regional_cargo }}" list="cargos-regional" class="form-control form-control-sm" placeholder="Presidente, Vice, Tesoureiro…">
                                                    <button type="submit" class="btn btn-sm btn-outline-primary mt-2"><i class="bi bi-floppy me-1"></i> Salvar cargo</button>
                                                </form>
                                            @endif
                                            @if ($nomesPerfis->contains('conselho_fiscal'))
                                                <form action="{{ route('usuarios.updateConselhoCargo', $user->id) }}" method="POST" class="mt-3">
                                                    @csrf
                                                    <label class="small text-muted">Cargo no Conselho Fiscal</label>
                                                    <select name="conselho_cargo" class="form-select form-select-sm">
                                                        <option value="">Não definido</option>
                                                        @foreach (\App\Support\Opcoes::de('cargo_conselho') as $chave => $nome)
                                                            <option value="{{ $chave }}" @selected($user->conselho_cargo === $chave)>{{ $nome }}</option>
                                                        @endforeach
                                                    </select>
                                                    <button type="submit" class="btn btn-sm btn-outline-primary mt-2">
                                                        <i class="bi bi-floppy me-1"></i> Salvar cargo
                                                    </button>
                                                </form>
                                            @endif
                                        </td>

                                        <td class="text-end">
                                            <div class="d-flex flex-column flex-xl-row justify-content-end gap-2">

                                                <form action="{{ route('usuarios.resetPassword', $user->id) }}" method="POST">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-warning w-100"
                                                        @disabled(!$user->associado)
                                                        title="{{ $user->associado ? 'A senha volta a ser o CPF do associado' : 'Só usuários vinculados a um associado' }}"
                                                        onclick="return confirm('A senha de {{ addslashes($user->name) }} passará a ser o CPF do associado, e a troca será exigida no próximo login. Continuar?')">
                                                        <i class="bi bi-key me-1"></i> Resetar senha
                                                    </button>
                                                </form>

                                                @hasanyrole('presidente|presidente_deliberativo')
                                                    @if (!$user->associado_id)
                                                        <form action="{{ route('usuarios.reenviarAcesso', $user->id) }}" method="POST">
                                                            @csrf
                                                            <button type="submit" class="btn btn-sm btn-outline-primary w-100" title="Novo link para criar ou trocar a senha, enviado ao e-mail">
                                                                <i class="bi bi-envelope me-1"></i> Reenviar acesso
                                                            </button>
                                                        </form>
                                                    @endif
                                                    @if ($user->associado_id && \Illuminate\Support\Facades\Schema::hasColumn('users', 'cargo_em_outra_conta'))
                                                        <form action="{{ route('usuarios.cargoEmOutraConta', $user->id) }}" method="POST"
                                                            onsubmit="return confirm('{{ $user->cargo_em_outra_conta ? 'Voltar a dar nesta conta os acessos do cargo na Diretoria?' : 'Esta é a conta pessoal de associado de quem tem outra conta para o cargo? Os setores dados pelo cargo saem desta conta (os marcados à mão continuam).' }}')">
                                                            @csrf
                                                            <button type="submit" class="btn btn-sm {{ $user->cargo_em_outra_conta ? 'btn-secondary' : 'btn-outline-secondary' }} w-100" title="Para quem tem duas contas: a da equipe (cargo) e a pessoal de associado">
                                                                <i class="bi bi-person-badge me-1"></i> {{ $user->cargo_em_outra_conta ? 'Só associado (cargo na outra conta)' : 'Cargo na outra conta' }}
                                                            </button>
                                                        </form>
                                                    @endif
                                                    @if ($user->two_factor_confirmed_at)
                                                        <form action="{{ route('usuarios.zerarDuasEtapas', $user->id) }}" method="POST"
                                                            onsubmit="const m = prompt('Zerar a verificação em duas etapas de {{ addslashes($user->name) }}? A senha não muda; no próximo login ele configura de novo com um QR Code novo. Fica registrado na auditoria.\n\nMotivo:'); if (!m) return false; this.motivo.value = m; return true;">
                                                            @csrf
                                                            <input type="hidden" name="motivo">
                                                            <button type="submit" class="btn btn-sm btn-outline-danger w-100" title="Para quem perdeu o código do aplicativo autenticador">
                                                                <i class="bi bi-shield-x me-1"></i> Zerar 2 etapas
                                                            </button>
                                                        </form>
                                                    @endif
                                                @endhasanyrole

                                                <form action="{{ route('usuarios.destroy', $user->id) }}" method="POST">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-danger w-100"
                                                        @disabled($ehVoceMesmo || $ehUltimoAdmin)
                                                        onclick="return confirm('Apagar o usuário {{ addslashes($user->name) }}? Esta ação não pode ser desfeita.')">
                                                        <i class="bi bi-trash me-1"></i> Apagar
                                                    </button>
                                                </form>

                                            </div>
                                        </td>

                                    </tr>
                                @endforeach

                            </tbody>

                        </table>

                    </div>

                    <div class="mt-3">
                        {{ $users->appends(request()->query())->links('pagination::bootstrap-5') }}
                    </div>

                @endif

            </div>
        </div>

    </div>

    <datalist id="cargos-regional">@foreach (\App\Support\Opcoes::rotulos('cargo_regional') as $c)<option value="{{ $c }}">@endforeach</datalist>
@endsection
