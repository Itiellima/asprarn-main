@extends('layouts.main')

@section('title', 'ASPRA-RN - Atendimento WhatsApp: números e setores')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <div class="small"><a href="{{ route('atendimento.index') }}">Atendimento WhatsApp</a> / Configurar</div>
        <h3 class="mb-1">Números e setores</h3>
        <p class="text-muted small">
            Cada número de WhatsApp da ASPRA (ADM, Jurídico, Financeiro, Plantão Jurídico…) tem uma <strong>instância</strong> no n8n/Evolution.
            O robô de cada número se apresenta como sistema e mostra no menu os setores marcados com um número de opção.
            Número com um setor só (ex.: Plantão Jurídico) vai direto para a fila desse setor.
        </p>

        <h5 class="mt-4">Números de WhatsApp</h5>
        @foreach ($canais->concat([null]) as $canal)
            <details class="card shadow-sm mb-2" @if (!$canal && $canais->isEmpty()) open @endif>
                <summary class="card-header" style="cursor:pointer">
                    @if ($canal)
                        <strong>{{ $canal->nome }}</strong> <span class="text-muted small">· instância {{ $canal->instancia }}{{ $canal->numero ? ' · ' . $canal->numero : '' }}</span>
                        @if ($canal->padrao)<span class="badge bg-primary">avisos automáticos</span>@endif
                        @unless ($canal->ativo)<span class="badge bg-secondary">desligado</span>@endunless
                        <div class="small text-muted">Menu: {{ $canal->filas->map(fn ($f) => $f->pivot->opcao . ' – ' . $f->nome)->join(' · ') ?: 'nenhum setor' }}</div>
                    @else
                        <strong><i class="bi bi-plus-lg"></i> Cadastrar outro número</strong>
                    @endif
                </summary>
                <div class="card-body">
                    <form method="POST" action="{{ $canal ? route('atendimento.config.canal.update', $canal) : route('atendimento.config.canal.store') }}" class="row g-2">
                        @csrf @if ($canal) @method('PUT') @endif
                        <div class="col-md-3"><label class="form-label small">Nome</label><input name="nome" value="{{ $canal?->nome }}" class="form-control form-control-sm" placeholder="Financeiro" required></div>
                        <div class="col-md-3"><label class="form-label small">Número (só para exibir)</label><input name="numero" value="{{ $canal?->numero }}" class="form-control form-control-sm" placeholder="(84) 9 ...."></div>
                        <div class="col-md-3"><label class="form-label small">Instância no n8n/Evolution</label><input name="instancia" value="{{ $canal?->instancia }}" class="form-control form-control-sm" placeholder="AspraFin" required></div>
                        <div class="col-md-3 d-flex align-items-end gap-3">
                            <div class="form-check"><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" class="form-check-input" @checked(!$canal || $canal->ativo)><label class="form-check-label small">Ligado</label></div>
                            <div class="form-check"><input type="checkbox" name="padrao" value="1" class="form-check-input" @checked($canal?->padrao)><label class="form-check-label small">Avisos automáticos</label></div>
                        </div>
                        <div class="col-md-2"><label class="form-label small">Abre às</label><input type="time" name="hora_inicio" value="{{ $canal?->hora_inicio ? substr($canal->hora_inicio, 0, 5) : '' }}" class="form-control form-control-sm"></div>
                        <div class="col-md-2"><label class="form-label small">Fecha às</label><input type="time" name="hora_fim" value="{{ $canal?->hora_fim ? substr($canal->hora_fim, 0, 5) : '' }}" class="form-control form-control-sm"></div>
                        <div class="col-md-8"><label class="form-label small">Dias (vazio nos horários = 24 horas)</label><div>
                            @php $dias = $canal ? explode(',', $canal->dias) : ['1','2','3','4','5']; @endphp
                            @foreach ([1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb', 7 => 'Dom'] as $n => $d)
                                <div class="form-check form-check-inline"><input type="checkbox" name="dias[]" value="{{ $n }}" class="form-check-input" @checked(in_array((string) $n, $dias, true))><label class="form-check-label small">{{ $d }}</label></div>
                            @endforeach
                        </div></div>
                        <div class="col-md-6"><label class="form-label small">Boas-vindas (vazio = texto padrão, que avisa que é um sistema)</label><textarea name="boas_vindas" rows="2" class="form-control form-control-sm">{{ $canal?->boas_vindas }}</textarea></div>
                        <div class="col-md-6"><label class="form-label small">Mensagem fora do horário (vazio = padrão)</label><textarea name="fora_do_horario" rows="2" class="form-control form-control-sm">{{ $canal?->fora_do_horario }}</textarea></div>
                        <div class="col-12"><label class="form-label small">Setores no menu deste número (número da opção; em branco = fora do menu)</label>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach ($filas as $f)
                                    @php $op = $canal?->filas->firstWhere('id', $f->id)?->pivot->opcao; @endphp
                                    <div class="input-group input-group-sm" style="width:auto">
                                        <input type="number" min="1" max="99" name="filas[{{ $f->id }}]" value="{{ $op }}" class="form-control" style="width:4.2rem">
                                        <span class="input-group-text">{{ $f->nome }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="col-12"><button class="btn btn-primary btn-sm">Salvar número</button></div>
                    </form>
                </div>
            </details>
        @endforeach

        <h5 class="mt-4">Setores e atendentes</h5>
        <div class="row g-2">
            @foreach ($filas->concat([null]) as $fila)
                <div class="col-md-6">
                    <div class="card shadow-sm h-100"><div class="card-body">
                        <form method="POST" action="{{ $fila ? route('atendimento.config.fila.update', $fila) : route('atendimento.config.fila.store') }}">
                            @csrf @if ($fila) @method('PUT') @endif
                            <div class="d-flex gap-2 mb-1">
                                <input name="nome" value="{{ $fila?->nome }}" class="form-control form-control-sm fw-semibold" placeholder="{{ $fila ? '' : 'Novo setor' }}" required>
                                <div class="form-check text-nowrap"><input type="hidden" name="ativa" value="0"><input type="checkbox" name="ativa" value="1" class="form-check-input" @checked(!$fila || $fila->ativa)><label class="form-check-label small">Ativo</label></div>
                            </div>
                            <input name="descricao" value="{{ $fila?->descricao }}" class="form-control form-control-sm mb-1" placeholder="Descrição no menu (ex.: mensalidades e pagamentos)">
                            <label class="small text-muted">Atendentes</label>
                            <select name="atendentes[]" multiple size="4" class="form-select form-select-sm mb-1">
                                @foreach ($equipe as $u)<option value="{{ $u->id }}" @selected($fila?->atendentes->contains($u))>{{ $u->name }}</option>@endforeach
                            </select>
                            <button class="btn btn-sm btn-outline-primary">{{ $fila ? 'Salvar setor' : 'Criar setor' }}</button>
                        </form>
                    </div></div>
                </div>
            @endforeach
        </div>
        <h5 class="mt-4">Fotos, documentos e áudios</h5>
        <div class="card shadow-sm"><div class="card-body">
            <p class="small mb-2">Em uso: <strong>{{ \App\Services\Whatsapp\ArquivoAtendimento::tamanho($uso['bytes']) }}</strong> em {{ $uso['arquivos'] }} arquivo(s), {{ $uso['guardados'] }} marcado(s) como “Guardado”.</p>
            <form method="POST" action="{{ route('atendimento.config.arquivos') }}" class="d-flex flex-wrap align-items-end gap-2">@csrf @method('PUT')
                <div><label class="form-label small" for="arquivos_dias">Apagar quantos dias depois de encerrar o atendimento</label>
                    <input type="number" min="7" max="3650" id="arquivos_dias" name="arquivos_dias" value="{{ old('arquivos_dias', $arquivosDias) }}" class="form-control form-control-sm" placeholder="não apagar"></div>
                <button class="btn btn-primary btn-sm">Salvar prazo</button>
            </form>
            <p class="small text-muted mt-2 mb-0">Em branco = nunca apaga. O texto da conversa continua, e o que estiver marcado como “Guardado” não é apagado. A limpeza roda de madrugada e o que foi apagado não volta.</p>
        </div></div>

        <p class="small text-muted mt-3">Presidentes e administrador veem e atendem todos os setores. Ctrl + clique para escolher mais de um atendente.</p>
    </div>
@endsection
