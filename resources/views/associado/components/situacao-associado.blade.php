<div class="container mb-3">
    <div class="card shadow-sm border-0">

        <div class="card-header bg-primary text-white text-center py-2">
            <strong>Situação do associado</strong>
        </div>

        <div class="card-body">

            <form action="{{ route('situacao.update', $associado->id) }}" method="POST">
                @csrf

                <div class="row g-2">
                    @foreach ($situacoes as $situacao)
                        <div class="col-6 col-md-3">
                            <label class="border rounded p-2 w-100 d-flex align-items-center gap-2">
                                <input
                                    class="form-check-input m-0"
                                    type="checkbox"
                                    name="situacoes[]"
                                    value="{{ $situacao->id }}"
                                    {{ $associado->situacoes->contains($situacao->id) ? 'checked' : '' }}>

                                <span>{{ $situacao->nome }}</span>
                            </label>
                        </div>
                    @endforeach
                </div>

                @if ($situacoes->count())
                    <div class="text-center mt-3">
                        <button class="btn btn-primary btn-sm px-4">
                            Salvar
                        </button>
                    </div>
                @else
                    <p class="text-muted text-center mb-0">
                        Nenhuma situação disponível.
                    </p>
                @endif

            </form>

            {{-- Situação militar: separada da filiação ("INATIVO" era usado para as duas coisas) --}}
            <hr>
            <form action="{{ route('associado.situacao-militar', $associado->id) }}" method="POST" class="d-flex flex-wrap align-items-center gap-2">
                @csrf
                <label class="small fw-semibold mb-0">Situação militar</label>
                <select name="situacao_militar" class="form-select form-select-sm w-auto">
                    <option value="">Não informada</option>
                    @foreach (\App\Models\Associado::SITUACOES_MILITARES as $chave => $nome)
                        <option value="{{ $chave }}" @selected($associado->situacao_militar === $chave)>{{ $nome }}</option>
                    @endforeach
                </select>
                <button class="btn btn-outline-primary btn-sm">Salvar</button>
                <span class="small text-muted">Reserva ou reformado continua associado normalmente.</span>
            </form>

            {{-- Filiação: campo fixo desfiliado_em (não depende das situações acima, que são etiquetas livres) --}}
            @php
                $movimentacoes = app(\App\Services\MovimentacaoAssociadoService::class);
                $ultimaDesfiliacao = $associado->desfiliado_em ? $movimentacoes->ultimaDesfiliacao($associado) : null;
            @endphp

            <hr>

            @if ($associado->desfiliado_em)
                @if (\App\Models\MovimentacaoAssociado::where('associado_id', $associado->id)->where('conferir', true)->exists())
                    <div class="alert alert-warning py-2 mb-2 small">
                        <i class="bi bi-exclamation-triangle me-1"></i> Desfiliação lançada pela carga inicial porque estava como INATIVO, <strong>ainda não conferida</strong>.
                        Pode ser militar da reserva ou reformado que continua associado.
                        @if (app(\App\Services\AprovacaoService::class)->podeDecidir(auth()->user(), 'associado_desfiliacao'))
                            <a href="{{ route('desfiliacoes.conferir', ['q' => $associado->cpf]) }}">Conferir agora</a>
                        @endif
                    </div>
                @endif
                <div class="alert alert-danger py-2 mb-2">
                    <i class="bi bi-person-dash me-1"></i>
                    <strong>Desfiliado em {{ $associado->desfiliado_em->format('d/m/Y') }}</strong>
                    @if ($ultimaDesfiliacao?->motivo)
                        · {{ $ultimaDesfiliacao->motivo }}
                    @endif
                    @if ($ultimaDesfiliacao?->observacao)
                        <div class="small">{{ $ultimaDesfiliacao->observacao }}</div>
                    @endif
                </div>

                <details @if ($errors->has('refiliacao_data')) open @endif>
                    <summary class="btn btn-outline-success btn-sm">
                        <i class="bi bi-person-check me-1"></i> Refiliar (voltar ao quadro)
                    </summary>
                    <form action="{{ route('associado.refiliar', $associado->id) }}" method="POST" class="border rounded p-3 mt-2 bg-light">
                        @csrf
                        <div class="row g-2">
                            <div class="col-md-3">
                                <label class="form-label small mb-1" for="refiliacao_data">Data da refiliação</label>
                                <input type="date" name="refiliacao_data" id="refiliacao_data" max="{{ now()->toDateString() }}"
                                    min="{{ $associado->desfiliado_em->toDateString() }}"
                                    value="{{ old('refiliacao_data', now()->toDateString()) }}"
                                    class="form-control form-control-sm @error('refiliacao_data') is-invalid @enderror">
                                @error('refiliacao_data') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-7">
                                <label class="form-label small mb-1" for="refiliacao_observacao">Observação</label>
                                <input type="text" name="refiliacao_observacao" id="refiliacao_observacao" maxlength="500"
                                    value="{{ old('refiliacao_observacao') }}" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button class="btn btn-success btn-sm w-100">Refiliar</button>
                            </div>
                        </div>
                        <div class="small text-muted mt-2">Tira a situação {{ \App\Services\MovimentacaoAssociadoService::SITUACAO_ETIQUETA }} e registra a refiliação no relatório.</div>
                    <div class="small text-muted mt-2">
                            @if (app(\App\Services\AprovacaoService::class)->precisaAutorizacao(auth()->user(), 'associado_refiliacao'))
                                Depende da autorização do presidente ou de quem ele delegou.
                            @endif
                        </div>
                    </form>
                </details>
            @else
                <details @if ($errors->hasAny(['desfiliacao_data', 'desfiliacao_motivo'])) open @endif>
                    <summary class="btn btn-outline-danger btn-sm">
                        <i class="bi bi-person-dash me-1"></i> Desfiliar
                    </summary>
                    <form action="{{ route('associado.desfiliar', $associado->id) }}" method="POST" class="border rounded p-3 mt-2 bg-light">
                        @csrf
                        <div class="row g-2">
                            <div class="col-md-3">
                                <label class="form-label small mb-1" for="desfiliacao_data">Data da desfiliação</label>
                                <input type="date" name="desfiliacao_data" id="desfiliacao_data" max="{{ now()->toDateString() }}"
                                    value="{{ old('desfiliacao_data', now()->toDateString()) }}"
                                    class="form-control form-control-sm @error('desfiliacao_data') is-invalid @enderror">
                                @error('desfiliacao_data') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small mb-1" for="desfiliacao_motivo">Motivo</label>
                                <select name="desfiliacao_motivo" id="desfiliacao_motivo"
                                    class="form-select form-select-sm @error('desfiliacao_motivo') is-invalid @enderror">
                                    <option value="">Selecione</option>
                                    @foreach (\App\Models\MovimentacaoAssociado::MOTIVOS_DESFILIACAO as $motivo)
                                        <option value="{{ $motivo }}" @selected(old('desfiliacao_motivo') === $motivo)>{{ $motivo }}</option>
                                    @endforeach
                                </select>
                                @error('desfiliacao_motivo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-1" for="desfiliacao_observacao">Observação</label>
                                <input type="text" name="desfiliacao_observacao" id="desfiliacao_observacao" maxlength="500"
                                    value="{{ old('desfiliacao_observacao') }}" class="form-control form-control-sm"
                                    placeholder="Ex.: pedido protocolado em mãos">
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button class="btn btn-danger btn-sm w-100">Desfiliar</button>
                            </div>
                        </div>
                        <div class="small text-muted mt-2">
                            Marca a situação {{ \App\Services\MovimentacaoAssociadoService::SITUACAO_ETIQUETA }} e entra no relatório de desfiliações.
                            @if (app(\App\Services\AprovacaoService::class)->precisaAutorizacao(auth()->user(), 'associado_desfiliacao'))
                                Depende da autorização do presidente ou de quem ele delegou.
                            @endif
                        </div>
                    </form>
                </details>
            @endif

        </div>
    </div>
</div>