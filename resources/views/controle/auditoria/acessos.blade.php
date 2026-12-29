@extends('layouts.main')

@section('title', 'ASPRA-RN - Acessos ao sistema')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    @php
        $horas = function (int $minutos) {
            $h = intdiv($minutos, 60);
            $m = $minutos % 60;
            return $h > 0 ? "{$h}h " . str_pad((string) $m, 2, '0', STR_PAD_LEFT) . 'min' : "{$m}min";
        };
    @endphp

    <div class="container py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h3 class="mb-0">Acessos ao sistema</h3>
                <small class="text-muted">Quem entrou, quando, por quanto tempo e de qual aparelho.</small>
            </div>
            <div class="d-flex gap-2 align-items-center">
                <span class="badge bg-success fs-6"><i class="bi bi-circle-fill me-1 small"></i>{{ $conectados }} conectado(s) agora</span>
                <a href="{{ route('auditoria.equipamentos') }}" class="btn btn-outline-primary">
                    <i class="bi bi-pc-display me-1"></i> Equipamentos com nome
                </a>
                <a href="{{ route('auditoria.index') }}" class="btn btn-outline-primary">
                    <i class="bi bi-list-check me-1"></i> Auditoria
                </a>
            </div>
        </div>

        <form method="GET" class="card shadow-sm mb-3">
            <div class="card-body row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small mb-1">Usuário</label>
                    <select name="usuario" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach ($usuarios as $u)
                            <option value="{{ $u->id }}" @selected(request('usuario') == $u->id)>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Aparelho</label>
                    <select name="equipamento" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        <option value="aspra" @selected(request('equipamento') === 'aspra')>Da ASPRA</option>
                        <option value="pessoal" @selected(request('equipamento') === 'pessoal')>Pessoais</option>
                        <option value="sem_nome" @selected(request('equipamento') === 'sem_nome')>Sem nome</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">De</label>
                    <input type="date" name="de" value="{{ $de->format('Y-m-d') }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">Até</label>
                    <input type="date" name="ate" value="{{ $ate?->format('Y-m-d') }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button class="btn btn-primary btn-sm flex-fill"><i class="bi bi-funnel me-1"></i> Filtrar</button>
                    <a href="{{ route('auditoria.acessos') }}" class="btn btn-outline-secondary btn-sm">Últimos 30 dias</a>
                </div>
            </div>
        </form>

        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card shadow-sm">
                    <div class="card-header"><strong>Tempo de uso no período</strong></div>
                    <ul class="list-group list-group-flush">
                        @forelse ($porUsuario as $linha)
                            <li class="list-group-item">
                                <div class="d-flex justify-content-between">
                                    <span>{{ $linha['usuario'] }}</span>
                                    <strong>{{ $horas($linha['minutos']) }}</strong>
                                </div>
                                <small class="text-muted">{{ $linha['acessos'] }} acesso(s) · último em {{ $linha['ultimo']->format('d/m/Y H:i') }}</small>
                                @if ($linha['na_aspra'] || $linha['pessoal'])
                                    <br><small><span class="text-success">{{ $linha['na_aspra'] }} em aparelho da ASPRA</span> · <span class="text-warning-emphasis">{{ $linha['pessoal'] }} em aparelho pessoal</span> · {{ $linha['acessos'] - $linha['na_aspra'] - $linha['pessoal'] }} sem nome</small>
                                @endif
                            </li>
                        @empty
                            <li class="list-group-item text-muted">Nenhum acesso no período.</li>
                        @endforelse
                    </ul>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="card shadow-sm">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Usuário</th>
                                    <th>Entrou</th>
                                    <th>Saiu</th>
                                    <th>Tempo</th>
                                    <th class="text-center">Páginas</th>
                                    <th>Aparelho</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($sessoes as $sessao)
                                    <tr>
                                        <td class="small">{{ $sessao->usuario?->name ?? '—' }}</td>
                                        <td class="small text-nowrap">{{ $sessao->entrou_em->format('d/m/Y H:i') }}</td>
                                        <td class="small text-nowrap">
                                            @if ($sessao->ativa())
                                                <span class="badge bg-success">Conectado</span>
                                            @else
                                                {{ $sessao->fim()->format('d/m/Y H:i') }}
                                                <br><span class="text-muted">{{ $sessao->situacaoDescricao() }}</span>
                                            @endif
                                        </td>
                                        <td class="small text-nowrap">{{ $sessao->duracaoDescricao() }}</td>
                                        <td class="small text-center">{{ $sessao->paginas }}</td>
                                        <td class="small" style="min-width:230px">
                                            @if ($sessao->equipamento)
                                                <span class="badge {{ $sessao->equipamento->da_aspra ? 'bg-success' : 'bg-warning text-dark' }}">
                                                    <i class="bi {{ $sessao->ehCelular() ? 'bi-phone' : 'bi-pc-display' }} me-1"></i>{{ $sessao->equipamento->nome }}
                                                </span>
                                                <span class="text-muted">{{ $sessao->equipamento->da_aspra ? 'da ASPRA' : 'pessoal' }}</span>
                                            @else
                                                <i class="bi {{ $sessao->ehCelular() ? 'bi-phone' : 'bi-pc-display' }}"></i> {{ $sessao->ehCelular() ? 'Celular' : 'Computador' }} sem nome
                                                @if ($sessao->marca_hash)
                                                    <a href="#nome-ap-{{ $sessao->id }}" data-bs-toggle="collapse" class="ms-1">Dar nome</a>
                                                @endif
                                            @endif
                                            <br><span class="text-muted">{{ $sessao->aparelho() }}</span>
                                            <br><span class="text-muted">IP {{ $sessao->ip ?? '—' }}</span>
                                            @if ($sessao->rede)
                                                <span class="badge {{ $sessao->rede->da_aspra ? 'bg-success-subtle text-success-emphasis' : 'bg-light text-dark border' }}">{{ $sessao->rede->nome }}</span>
                                            @elseif ($sessao->ip)
                                                <a href="#nome-ip-{{ $sessao->id }}" data-bs-toggle="collapse" class="ms-1">Dar nome ao IP</a>
                                            @endif
                                            @foreach (['ap' => ['nomearAparelho', 'Nome do aparelho (ex.: Computador da recepção)'], 'ip' => ['nomearIp', 'Nome do IP (ex.: Internet da sede)']] as $k => [$rota, $dica])
                                                <form method="POST" action="{{ route('auditoria.' . $rota, $sessao) }}" id="nome-{{ $k }}-{{ $sessao->id }}" class="collapse border rounded p-2 mt-1 bg-light">@csrf
                                                    <input name="nome" class="form-control form-control-sm mb-1" maxlength="120" required placeholder="{{ $dica }}">
                                                    <label class="me-2"><input type="radio" name="da_aspra" value="1" checked> Da ASPRA</label>
                                                    <label><input type="radio" name="da_aspra" value="0"> Pessoal</label>
                                                    <button class="btn btn-primary btn-sm py-0 ms-2">Salvar</button>
                                                </form>
                                            @endforeach
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted py-4">Nenhum acesso no período.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="mt-3">{{ $sessoes->links('pagination::bootstrap-5') }}</div>
            </div>
        </div>
    </div>
@endsection
