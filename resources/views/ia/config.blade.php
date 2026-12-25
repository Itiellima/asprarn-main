@extends('layouts.main')

@section('title', 'ASPRA-RN - Inteligência artificial')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <h3 class="mb-1">Inteligência artificial</h3>
        <p class="text-muted small">Duas formas de usar IA no sistema: o <strong>assistente</strong> dentro das telas (botão "Pedir à IA") e o <strong>conector</strong>, que deixa as contas do Claude da ASPRA consultarem o sistema e prepararem rascunhos pelo chat. Nos dois, a IA só lê e rascunha: quem assina, envia, tramita e decide é sempre uma pessoa da equipe.</p>

        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        <form method="POST" action="{{ route('ia.config.salvar') }}">
            @csrf
            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="card shadow-sm h-100">
                        <div class="card-header bg-primary text-white"><strong>1. Assistente dentro do sistema</strong></div>
                        <div class="card-body small">
                            <div class="form-check form-switch mb-3"><input type="hidden" name="ativo" value="0">
                                <input class="form-check-input" type="checkbox" name="ativo" value="1" id="ativo" @checked($c->ativo)>
                                <label class="form-check-label fw-semibold" for="ativo">Assistente ligado</label></div>
                            <label class="form-label">Qual IA</label>
                            <select name="provedor" class="form-select form-select-sm mb-1">
                                @foreach (\App\Models\IaConfiguracao::PROVEDORES as $k => $v)<option value="{{ $k }}" @selected($c->provedor === $k)>{{ $v }}</option>@endforeach
                            </select>
                            <div class="mb-2">Chave no servidor:
                                Claude {!! $chaveAnthropic ? '<span class="badge bg-success">configurada</span>' : '<span class="badge bg-secondary">não configurada</span>' !!} ·
                                Outra IA {!! $chaveOpenAi ? '<span class="badge bg-success">configurada</span>' : '<span class="badge bg-secondary">não configurada</span>' !!}
                                <div class="text-muted">A chave nunca aparece nem é digitada aqui: o desenvolvedor coloca no arquivo .env do servidor (IA_ANTHROPIC_KEY ou IA_OPENAI_KEY).</div></div>
                            <label class="form-label">Modelo</label>
                            <input name="modelo" class="form-control form-control-sm mb-1" value="{{ $c->modelo }}" required maxlength="80">
                            <div class="text-muted mb-3">Claude: ex. claude-sonnet-5-5 (equilíbrio) ou claude-haiku-5-5 (mais barato). Outra IA: o nome do modelo daquele serviço.</div>
                            <label class="form-label">Funções ligadas</label>
                            @foreach (\App\Models\IaConfiguracao::FUNCOES as $k => [$nome, $explica])
                                <div class="form-check"><input class="form-check-input" type="checkbox" name="funcoes[]" value="{{ $k }}" id="f_{{ $k }}" @checked(in_array($k, $c->funcoes ?? []))>
                                    <label class="form-check-label" for="f_{{ $k }}"><strong>{{ $nome }}</strong> – {{ $explica }}</label></div>
                            @endforeach
                            <div class="row g-2 mt-2">
                                <div class="col-6"><label class="form-label">Limite por pessoa por mês</label><input type="number" name="limite_mensal" class="form-control form-control-sm" value="{{ $c->limite_mensal }}" min="0"><div class="text-muted">0 = sem limite</div></div>
                                <div class="col-6 d-flex align-items-end"><div class="form-check"><input type="hidden" name="mascarar_dados" value="0">
                                    <input class="form-check-input" type="checkbox" name="mascarar_dados" value="1" id="masc" @checked($c->mascarar_dados)>
                                    <label class="form-check-label" for="masc">Esconder CPF, telefone e e-mail antes de mandar para a IA</label></div></div>
                            </div>
                            <label class="form-label mt-3">Orientação geral da ASPRA para a IA</label>
                            <textarea name="instrucoes" rows="4" class="form-control form-control-sm">{{ $c->instrucoes }}</textarea>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-primary text-white"><strong>2. Conector: usar o sistema de dentro do Claude</strong></div>
                        <div class="card-body small">
                            <div class="form-check form-switch mb-2"><input type="hidden" name="conector_ativo" value="0">
                                <input class="form-check-input" type="checkbox" name="conector_ativo" value="1" id="con" @checked($c->conector_ativo)>
                                <label class="form-check-label fw-semibold" for="con">Conector ligado</label></div>
                            <p class="mb-2">Cada pessoa da equipe gera a própria chave em <em>Inteligência artificial → Conectar ao Claude</em> e adiciona no Claude dela (como a RUK). O Claude passa a consultar associados, processos, casos e pendências e a criar rascunhos, sempre com os limites do perfil daquela pessoa. Não usa a chave da API acima: funciona com as contas do Claude que a ASPRA já tem.</p>
                            <label class="form-label">Validade da chave (dias)</label>
                            <input type="number" name="conector_validade_dias" class="form-control form-control-sm w-auto" value="{{ $c->conector_validade_dias }}" min="0" max="365">
                            <div class="text-muted">0 = não vence. Recomendado: 90.</div>
                        </div>
                    </div>
                    <div class="card shadow-sm mb-4 border-danger-subtle">
                        <div class="card-header bg-danger-subtle"><strong><i class="bi bi-shield-lock"></i> Segurança dos dados dos associados</strong></div>
                        <div class="card-body small">
                            @foreach (\App\Models\IaConfiguracao::NIVEIS as $n => [$nome, $explica])
                                <div class="form-check mb-2"><input class="form-check-input" type="radio" name="nivel_dados" value="{{ $n }}" id="niv{{ $n }}" @checked($c->nivel() === $n)>
                                    <label class="form-check-label" for="niv{{ $n }}"><strong>{{ $nome }}</strong><br><span class="text-muted">{{ $explica }}</span></label></div>
                            @endforeach
                            <div class="fw-semibold mt-3">Quem pode liberar os dados pessoais de um associado para a IA, caso a caso</div>
                            <div class="text-muted mb-1">A pessoa marca "Liberar os dados pessoais" e escreve o motivo; a liberação vale só para aquele pedido e fica na auditoria com o nome de quem liberou.</div>
                            @foreach ($perfis->reject(fn ($p) => $p === 'estagiario') as $p)
                                <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="perfis_liberam_dados[]" value="{{ $p }}" id="lib_{{ $p }}" @checked(in_array($p, $c->perfis_liberam_dados ?? []))>
                                    <label class="form-check-label" for="lib_{{ $p }}">{{ ucfirst(str_replace('_', ' ', $p)) }}</label></div>
                            @endforeach
                        </div>
                    </div>
                    <div class="card shadow-sm">
                        <div class="card-header"><strong>Quem pode usar (assistente e conector)</strong></div>
                        <div class="card-body small">
                            @foreach ($perfis as $p)
                                <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="perfis[]" value="{{ $p }}" id="p_{{ $p }}" @checked(in_array($p, $c->perfis ?? []))>
                                    <label class="form-check-label" for="p_{{ $p }}">{{ ucfirst(str_replace('_', ' ', $p)) }}</label></div>
                            @endforeach
                            <div class="text-muted mt-2">Associados nunca usam a IA. Cada pessoa só vê, pela IA, o que o perfil dela já vê no sistema. Processos e casos sigilosos não saem do sistema.</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="text-end mt-3"><button class="btn btn-primary">Salvar configuração</button></div>
        </form>

        <div class="row g-4 mt-1">
            <div class="col-lg-6">
                <div class="card shadow-sm">
                    <div class="card-header"><strong>Uso neste mês</strong> <span class="small text-muted">(o texto enviado e recebido não é guardado)</span></div>
                    <table class="table table-sm small mb-0"><thead class="table-light"><tr><th>Pessoa</th><th>Onde</th><th>Usos</th><th>Falhas</th><th>Tokens (entrada/saída)</th></tr></thead><tbody>
                        @forelse ($usosMes as $u)
                            <tr><td>{{ $u->user?->name }}</td><td>{{ $u->provedor === 'conector' ? 'Conector' : 'Assistente' }}</td><td>{{ $u->n }}</td><td>{{ $u->falhas }}</td><td>{{ number_format($u->entrada, 0, ',', '.') }} / {{ number_format($u->saida, 0, ',', '.') }}</td></tr>
                        @empty<tr><td colspan="5" class="text-muted">Nenhum uso neste mês.</td></tr>@endforelse
                    </tbody></table>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card shadow-sm">
                    <div class="card-header"><strong>Chaves do conector em uso</strong></div>
                    <table class="table table-sm small mb-0"><thead class="table-light"><tr><th>Pessoa</th><th>Nome</th><th>Último uso</th><th>Vence</th><th></th></tr></thead><tbody>
                        @forelse ($tokens as $t)
                            <tr><td>{{ $t->user?->name }}</td><td>{{ $t->nome }} (…{{ $t->final }})</td><td>{{ $t->ultimo_uso_em?->format('d/m/Y H:i') ?? '—' }}</td><td>{{ $t->expira_em?->format('d/m/Y') ?? 'não vence' }}</td>
                                <td><form method="POST" action="{{ route('ia.config.revogar', $t) }}">@csrf<button class="btn btn-sm btn-outline-danger py-0">Revogar</button></form></td></tr>
                        @empty<tr><td colspan="5" class="text-muted">Nenhuma chave.</td></tr>@endforelse
                    </tbody></table>
                </div>
            </div>
        </div>
        <div class="card shadow-sm mt-4">
            <div class="card-header"><strong><i class="bi bi-shield-exclamation"></i> Últimas liberações de dados pessoais para a IA</strong> <a class="small ms-2" href="{{ route('auditoria.index', ['evento' => 'ia_dados_liberados']) }}">ver todas na auditoria</a></div>
            <table class="table table-sm small mb-0"><thead class="table-light"><tr><th>Quando</th><th>Quem liberou</th><th>O quê e por quê</th></tr></thead><tbody>
                @forelse ($liberacoes as $l)
                    <tr><td class="text-nowrap">{{ $l->created_at?->format('d/m/Y H:i') }}</td><td>{{ $l->user_nome }}</td><td>{{ $l->recurso_descricao }}</td></tr>
                @empty<tr><td colspan="3" class="text-muted">Nenhuma liberação.</td></tr>@endforelse
            </tbody></table>
        </div>
    </div>
@endsection
