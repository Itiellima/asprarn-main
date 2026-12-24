@extends('layouts.main')

@section('title', 'ASPRA-RN - Atendimento')

@section('content')
    @include('juridico._nav')

    @php
        $a = $atendimento;
        $abrirRemarcar = session('conflitos') || $errors->hasAny(['data_hora', 'advogado_id']);
        $abrirEditar = $errors->hasAny(['modalidade', 'local', 'link', 'assunto']);
        $abrirCancelar = $errors->has('motivo_cancelamento');
    @endphp

    <div class="container py-4" style="max-width: 960px">
        <a href="{{ route('atendimentos.index') }}" class="small text-decoration-none">&larr; Agenda</a>

        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
            <h3 class="mb-0">
                Atendimento · {{ $a->data_hora->format('d/m/Y \à\s H:i') }}
            </h3>
            <span class="badge fs-6 bg-{{ $a->statusCor() }}">
                {{ $a->atrasado() ? 'Pendente de fechar' : $a->statusDescricao() }}
            </span>
        </div>

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card shadow-sm mb-4">
                    <div class="card-header bg-primary text-white">Dados</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-4">Atendido</dt>
                            <dd class="col-sm-8">
                                @if ($a->paraDependente())
                                    {{ $a->dependente_nome }}
                                    @if ($a->dependente_parentesco) ({{ $a->dependente_parentesco }}) @endif
                                    <br><small class="text-muted">dependente de</small>
                                    <a href="{{ route('associado.show', $a->associado_id) }}">{{ $a->associado?->nome }}</a>
                                @else
                                    <a href="{{ route('associado.show', $a->associado_id) }}">{{ $a->associado?->nome }}</a>
                                @endif
                            </dd>

                            <dt class="col-sm-4">Advogado</dt>
                            <dd class="col-sm-8">
                                {{ $a->advogado?->nome }}
                                @if ($a->advogado?->oab) <small class="text-muted">· OAB {{ $a->advogado->oab }}</small> @endif
                            </dd>

                            <dt class="col-sm-4">Data e hora</dt>
                            <dd class="col-sm-8">
                                {{ $a->data_hora->format('d/m/Y H:i') }} a {{ $a->data_hora->copy()->addMinutes(\App\Models\Atendimento::DURACAO_MINUTOS)->format('H:i') }}
                            </dd>

                            <dt class="col-sm-4">Modalidade</dt>
                            <dd class="col-sm-8">
                                @if ($a->modalidade === \App\Models\Atendimento::ONLINE)
                                    Online ·
                                    @if ($a->link)
                                        <a href="{{ $a->link }}" target="_blank" rel="noopener noreferrer">{{ \Illuminate\Support\Str::limit($a->link, 50) }}</a>
                                    @else
                                        <span class="text-warning">link ainda não informado</span>
                                    @endif
                                @else
                                    Presencial · {{ $a->local ?: 'Sede' }}
                                @endif
                            </dd>

                            <dt class="col-sm-4">Assunto</dt>
                            <dd class="col-sm-8" style="white-space: pre-line">{{ $a->assunto }}</dd>

                            <dt class="col-sm-4">Marcado por</dt>
                            <dd class="col-sm-8">{{ $a->criador->name ?? '—' }} em {{ $a->created_at->format('d/m/Y H:i') }}</dd>

                            @if (!$a->aberto())
                                <dt class="col-sm-4">{{ $a->statusDescricao() }} por</dt>
                                <dd class="col-sm-8">{{ $a->fechador->name ?? '—' }} em {{ $a->fechado_em?->format('d/m/Y H:i') }}</dd>
                            @endif

                            @if ($a->status === \App\Models\Atendimento::CANCELADO)
                                <dt class="col-sm-4">Motivo</dt>
                                <dd class="col-sm-8" style="white-space: pre-line">{{ $a->motivo_cancelamento }}</dd>
                            @endif
                        </dl>
                    </div>
                </div>

                @if ($a->status === \App\Models\Atendimento::CONCLUIDO)
                    <div class="card shadow-sm mb-4">
                        <div class="card-header">
                            <i class="bi bi-lock me-1"></i> Resumo
                            <small class="text-muted">(só admin e moderador; o associado não vê)</small>
                        </div>
                        <div class="card-body" style="white-space: pre-line">{{ $a->resumo ?: 'Sem resumo registrado.' }}</div>
                    </div>
                @endif

                @if ($a->remarcacoes->isNotEmpty())
                    <div class="card shadow-sm">
                        <div class="card-header">Remarcações</div>
                        <ul class="list-group list-group-flush small">
                            @foreach ($a->remarcacoes as $r)
                                <li class="list-group-item">
                                    De <strong>{{ $r->data_hora_anterior->format('d/m/Y H:i') }}</strong>
                                    para <strong>{{ $r->data_hora_nova->format('d/m/Y H:i') }}</strong>
                                    @if ($r->advogado_anterior_id !== $r->advogado_novo_id)
                                        · advogado: {{ $r->advogadoAnterior->nome ?? '—' }} → {{ $r->advogadoNovo->nome ?? '—' }}
                                    @endif
                                    <br><span class="text-muted">por {{ $r->usuario->name ?? '—' }} em {{ $r->created_at->format('d/m/Y H:i') }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            <div class="col-lg-5">
                @include('juridico._abrir_caso', ['caso' => $a->caso, 'acao' => route('juridico.caso.atendimento', $a), 'titulo' => $a->assunto])
                @if ($a->aberto())
                    {{-- Fechar --}}
                    <div class="card shadow-sm mb-3">
                        <div class="card-header bg-primary text-white">Registrar</div>
                        <div class="card-body">
                            @if ($a->podeFechar())
                                <form method="POST" action="{{ route('atendimentos.concluir', $a) }}" class="mb-2">
                                    @csrf
                                    <label for="resumo" class="form-label">Resumo <small class="text-muted">(opcional, só a diretoria vê)</small></label>
                                    <textarea id="resumo" name="resumo" rows="4" maxlength="5000" class="form-control mb-2">{{ old('resumo') }}</textarea>
                                    <button class="btn btn-success w-100"><i class="bi bi-check-lg me-1"></i> Concluído</button>
                                </form>
                                <form method="POST" action="{{ route('atendimentos.faltou', $a) }}"
                                    onsubmit="return confirm('Registrar que o atendido faltou?')">
                                    @csrf
                                    <button class="btn btn-warning w-100"><i class="bi bi-person-x me-1"></i> Faltou</button>
                                </form>
                            @else
                                <p class="text-muted mb-0">
                                    Concluído ou faltou podem ser registrados a partir de {{ $a->data_hora->format('d/m/Y \à\s H:i') }}.
                                </p>
                            @endif
                        </div>
                    </div>

                    <div class="accordion shadow-sm" id="acoes">
                        {{-- Remarcar --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button {{ $abrirRemarcar ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#remarcar">
                                    <i class="bi bi-calendar-event me-2"></i> Remarcar
                                </button>
                            </h2>
                            <div id="remarcar" class="accordion-collapse collapse {{ $abrirRemarcar ? 'show' : '' }}" data-bs-parent="#acoes">
                                <form method="POST" action="{{ route('atendimentos.remarcar', $a) }}" class="accordion-body">
                                    @csrf
                                    @method('PUT')
                                    @include('atendimentos._conflitos', ['id' => 'remarcar'])
                                    <div class="mb-2">
                                        <label for="remarcar-advogado" class="form-label">Advogado</label>
                                        <select id="remarcar-advogado" name="advogado_id" class="form-select @error('advogado_id') is-invalid @enderror" required>
                                            @unless ($a->advogado?->ativo)
                                                <option value="">Escolha um advogado ativo</option>
                                            @endunless
                                            @foreach ($advogados as $advogado)
                                                <option value="{{ $advogado->id }}" @selected(old('advogado_id', $a->advogado_id) == $advogado->id)>{{ $advogado->nome }}</option>
                                            @endforeach
                                        </select>
                                        @error('advogado_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="mb-2">
                                        <label for="remarcar-data" class="form-label">Nova data e hora</label>
                                        <input type="datetime-local" id="remarcar-data" name="data_hora" required step="300"
                                            class="form-control @error('data_hora') is-invalid @enderror"
                                            value="{{ old('data_hora', $a->data_hora->format('Y-m-d\TH:i')) }}">
                                        @error('data_hora') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                    <button class="btn btn-primary w-100">Remarcar</button>
                                </form>
                            </div>
                        </div>

                        {{-- Editar detalhes --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button {{ $abrirEditar ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#editar">
                                    <i class="bi bi-pencil me-2"></i> Editar local, link ou assunto
                                </button>
                            </h2>
                            <div id="editar" class="accordion-collapse collapse {{ $abrirEditar ? 'show' : '' }}" data-bs-parent="#acoes">
                                <form method="POST" action="{{ route('atendimentos.update', $a) }}" class="accordion-body">
                                    @csrf
                                    @method('PUT')
                                    @include('atendimentos._modalidade', ['atendimento' => $a])
                                    <div class="mb-2">
                                        <label for="editar-assunto" class="form-label">Assunto</label>
                                        <textarea id="editar-assunto" name="assunto" rows="3" required maxlength="2000"
                                            class="form-control @error('assunto') is-invalid @enderror">{{ old('assunto', $a->assunto) }}</textarea>
                                        @error('assunto') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                    <button class="btn btn-primary w-100">Salvar</button>
                                </form>
                            </div>
                        </div>

                        {{-- Cancelar --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button text-danger {{ $abrirCancelar ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#cancelar">
                                    <i class="bi bi-x-circle me-2"></i> Cancelar atendimento
                                </button>
                            </h2>
                            <div id="cancelar" class="accordion-collapse collapse {{ $abrirCancelar ? 'show' : '' }}" data-bs-parent="#acoes">
                                <form method="POST" action="{{ route('atendimentos.cancelar', $a) }}" class="accordion-body"
                                    onsubmit="return confirm('Cancelar este atendimento?')">
                                    @csrf
                                    <label for="motivo_cancelamento" class="form-label">Motivo</label>
                                    <textarea id="motivo_cancelamento" name="motivo_cancelamento" rows="3" required minlength="5" maxlength="1000"
                                        class="form-control mb-1 @error('motivo_cancelamento') is-invalid @enderror"
                                        placeholder="Ex.: associado avisou que não poderá vir.">{{ old('motivo_cancelamento') }}</textarea>
                                    @error('motivo_cancelamento') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    <div class="form-text mb-2">O associado vê o motivo no painel.</div>
                                    <button class="btn btn-danger w-100">Cancelar atendimento</button>
                                </form>
                            </div>
                        </div>
                    </div>
                @else
                    <div class="alert alert-light border">
                        Atendimento encerrado: não pode ser remarcado nem reaberto.
                        Para um novo atendimento,
                        <a href="{{ route('atendimentos.create', ['associado' => $a->associado_id]) }}">marque outro</a>.
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
