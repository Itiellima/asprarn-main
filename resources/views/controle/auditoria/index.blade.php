@extends('layouts.main')

@section('title', 'ASPRA-RN - Auditoria')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    @php
        $rotulos = [
            'Associado' => 'Associado', 'User' => 'Usuário', 'Endereco' => 'Endereço', 'Contato' => 'Contato',
            'DadosBancarios' => 'Dados bancários', 'HistoricoSituacoes' => 'Histórico de situação',
            'Pagamento' => 'Pagamento', 'FinanceiroLancamento' => 'Lançamento financeiro',
            'FinanceiroContaBancaria' => 'Conta bancária', 'FinanceiroCategoria' => 'Categoria financeira',
            'Plano' => 'Plano', 'Atendimento' => 'Atendimento', 'Advogado' => 'Advogado',
            'AcaoJudicial' => 'Ação judicial', 'Diretoria' => 'Diretoria', 'DiretoriaMembro' => 'Membro da diretoria',
            'DiretoriaFuncao' => 'Função da diretoria', 'Situacao' => 'Situação', 'Funcionario' => 'Funcionário',
            'Empresa' => 'Empresa', 'PrestadorDeServicoAutonomo' => 'Prestador de serviço',
            'Regional' => 'Regional', 'Aprovacao' => 'Autorização', 'SessaoAcesso' => 'Acesso', 'Auditoria' => 'Auditoria',
        ];
    @endphp

    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h3 class="mb-0">Auditoria</h3>
                <small class="text-muted">Quem fez o quê, quando e de onde. Os registros não podem ser alterados nem apagados.</small>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('auditoria.acessos') }}" class="btn btn-outline-primary">
                    <i class="bi bi-clock-history me-1"></i> Acessos ao sistema
                </a>
                <a href="{{ route('auditoria.exportar', request()->query()) }}" class="btn btn-outline-success">
                    <i class="bi bi-file-earmark-spreadsheet me-1"></i> Exportar (Excel)
                </a>
            </div>
        </div>

        <div class="row g-3 mb-3">
            @foreach ([
                ['Registros hoje', $resumo['hoje'], 'primary', 'bi-activity'],
                ['Alterações hoje', $resumo['alteracoes_hoje'], 'info', 'bi-pencil-square'],
                ['Exclusões em 30 dias', $resumo['exclusoes_30d'], 'danger', 'bi-trash'],
                ['Logins com falha em 7 dias', $resumo['falhas_login_7d'], 'warning', 'bi-shield-exclamation'],
            ] as [$titulo, $valor, $cor, $icone])
                <div class="col-6 col-lg-3">
                    <div class="card shadow-sm border-0 border-start border-4 border-{{ $cor }}">
                        <div class="card-body py-2">
                            <small class="text-muted"><i class="bi {{ $icone }} me-1"></i>{{ $titulo }}</small>
                            <div class="fs-4 fw-semibold">{{ $valor }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <form method="GET" class="card shadow-sm mb-3">
            <div class="card-body row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small mb-1">Usuário</label>
                    <select name="usuario" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach ($usuarios as $u)
                            <option value="{{ $u->id }}" @selected(request('usuario') == $u->id)>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Ação</label>
                    <select name="evento" class="form-select form-select-sm">
                        <option value="">Todas</option>
                        @foreach ($eventos as $chave => [$nome])
                            <option value="{{ $chave }}" @selected(request('evento') === $chave)>{{ $nome }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Registro</label>
                    <select name="recurso" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach ($recursos as $recurso)
                            <option value="{{ $recurso }}" @selected(request('recurso') === $recurso)>{{ $rotulos[$recurso] ?? $recurso }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Regional</label>
                    <select name="regional" class="form-select form-select-sm">
                        <option value="">Todas</option>
                        @foreach ($regionais as $r)
                            <option value="{{ $r->id }}" @selected(request('regional') == $r->id)>{{ $r->nome }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">De</label>
                    <input type="date" name="de" value="{{ request('de') }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">Até</label>
                    <input type="date" name="ate" value="{{ request('ate') }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-9">
                    <input type="text" name="busca" value="{{ request('busca') }}" class="form-control form-control-sm"
                        placeholder="Buscar pelo nome do associado, do usuário ou do registro">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button class="btn btn-primary btn-sm flex-fill"><i class="bi bi-funnel me-1"></i> Filtrar</button>
                    <a href="{{ route('auditoria.index') }}" class="btn btn-outline-secondary btn-sm">Limpar</a>
                </div>
            </div>
        </form>

        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-nowrap">Data e hora</th>
                            <th>Usuário</th>
                            <th>Ação</th>
                            <th>Registro</th>
                            <th>O que mudou</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($registros as $registro)
                            <tr>
                                <td class="text-nowrap small">
                                    {{ $registro->created_at->format('d/m/Y') }}<br>
                                    <span class="text-muted">{{ $registro->created_at->format('H:i:s') }}</span>
                                </td>
                                <td class="small">
                                    {{ $registro->user_nome ?? 'Sistema' }}
                                    @if ($registro->regional)
                                        <br><span class="text-muted">{{ $registro->regional->nome }}</span>
                                    @endif
                                </td>
                                <td><span class="badge bg-{{ $registro->eventoCor() }}">{{ $registro->eventoDescricao() }}</span></td>
                                <td class="small">
                                    @if ($registro->recurso_tipo)
                                        <span class="text-muted">{{ $rotulos[$registro->recurso_tipo] ?? $registro->recurso_tipo }}</span><br>
                                    @endif
                                    {{ $registro->recurso_descricao }}
                                </td>
                                <td class="small text-muted">
                                    @if ($registro->evento === 'alterado')
                                        {{ \Illuminate\Support\Str::limit(implode(', ', array_keys($registro->depois ?? [])), 60) }}
                                    @elseif ($registro->evento === 'perfis_alterados')
                                        {{ $registro->antes['perfis'] ?? '' }} → {{ $registro->depois['perfis'] ?? '' }}
                                    @endif
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('auditoria.show', $registro) }}" class="btn btn-sm btn-outline-primary">Detalhes</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">Nenhum registro encontrado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-3">{{ $registros->links('pagination::bootstrap-5') }}</div>
    </div>
@endsection
