@extends('layouts.main')

@section('title', 'ASPRA-RN - Marcar atendimento')

@section('content')
    @include('juridico._nav')

    <div class="container py-4" style="max-width: 860px">
        <h3 class="mb-3">Marcar atendimento</h3>

        @if (!$associado)
            {{-- Passo 1: escolher o associado --}}
            <div class="card shadow-sm">
                <div class="card-header bg-primary text-white">1. Associado</div>
                <div class="card-body">
                    <form method="GET" action="{{ route('atendimentos.create') }}" class="d-flex gap-2 mb-3">
                        <input type="search" name="busca" value="{{ $busca }}" class="form-control" autofocus
                            placeholder="Nome, CPF ou matrícula (mínimo 3 caracteres)" minlength="3" required>
                        <button class="btn btn-primary"><i class="bi bi-search"></i></button>
                    </form>

                    @if (mb_strlen($busca) >= 3)
                        @forelse ($resultados as $resultado)
                            <div class="d-flex justify-content-between align-items-center border-bottom py-2">
                                <div>
                                    <strong>{{ $resultado->nome }}</strong><br>
                                    <small class="text-muted">
                                        CPF {{ \App\Helpers\CpfHelper::formatar((string) $resultado->cpf) }}
                                        @if ($resultado->matricula) · Matrícula {{ $resultado->matricula }} @endif
                                    </small>
                                </div>
                                <a href="{{ route('atendimentos.create', ['associado' => $resultado->id]) }}" class="btn btn-sm btn-outline-primary">Selecionar</a>
                            </div>
                        @empty
                            <p class="text-muted mb-0">
                                Nenhum associado encontrado. O atendimento é para associados cadastrados:
                                se a pessoa ainda não está no sistema, cadastre-a primeiro.
                            </p>
                        @endforelse
                        @if ($resultados->count() === 20)
                            <p class="small text-muted mt-2 mb-0">Mostrando os 20 primeiros. Refine a busca se não encontrou.</p>
                        @endif
                    @endif
                </div>
            </div>
        @else
            {{-- Passo 2: dados do atendimento --}}
            <form method="POST" action="{{ route('atendimentos.store') }}" class="card shadow-sm">
                @csrf
                <input type="hidden" name="associado_id" value="{{ $associado->id }}">
                @if (request('pedido') && ($pedidoAt = \App\Models\AtendimentoPedido::where('id', request('pedido'))->where('associado_id', $associado->id)->where('status', 'pendente')->first()))
                    <input type="hidden" name="pedido_id" value="{{ $pedidoAt->id }}">
                    <div class="alert alert-info small m-3 mb-0"><strong>Pedido do associado:</strong> {{ \App\Models\AtendimentoPedido::AREAS[$pedidoAt->area] ?? $pedidoAt->area }} · {{ $pedidoAt->modalidade }}{{ $pedidoAt->para ? ' · para ' . $pedidoAt->para : '' }}<br>
                        {{ $pedidoAt->assunto }}@if ($pedidoAt->preferencia)<br><em>Prefere: {{ $pedidoAt->preferencia }}</em>@endif</div>
                @endif

                <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                    <span>Associado: <strong>{{ $associado->nome }}</strong></span>
                    <a href="{{ route('atendimentos.create') }}" class="btn btn-sm btn-light">Trocar</a>
                </div>

                <div class="card-body">
                    @include('atendimentos._conflitos')

                    @php $para = old('para', 'associado'); @endphp
                    <div class="mb-3">
                        <span class="form-label d-block">Atendimento para</span>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="para" id="para-associado" value="associado" @checked($para === 'associado')>
                            <label class="form-check-label" for="para-associado">O próprio associado</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="para" id="para-dependente" value="dependente" @checked($para === 'dependente')>
                            <label class="form-check-label" for="para-dependente">Um dependente</label>
                        </div>
                    </div>

                    <div class="row g-2 mb-3" id="campos-dependente">
                        <div class="col-md-8">
                            <label for="dependente_nome" class="form-label">Nome do dependente</label>
                            <input type="text" id="dependente_nome" name="dependente_nome" maxlength="255"
                                class="form-control @error('dependente_nome') is-invalid @enderror" value="{{ old('dependente_nome') }}">
                            @error('dependente_nome') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="dependente_parentesco" class="form-label">Parentesco</label>
                            <input type="text" id="dependente_parentesco" name="dependente_parentesco" maxlength="50"
                                list="parentescos" placeholder="Filho(a), cônjuge..."
                                class="form-control @error('dependente_parentesco') is-invalid @enderror" value="{{ old('dependente_parentesco') }}">
                            <datalist id="parentescos">
                                <option value="Cônjuge"><option value="Companheiro(a)"><option value="Filho(a)">
                                <option value="Pai"><option value="Mãe"><option value="Enteado(a)">
                            </datalist>
                        </div>
                        @if ($associado->dependentes)
                            <div class="col-12 form-text">Dependentes no cadastro: {{ $associado->dependentes }}</div>
                        @endif
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-7">
                            <label for="advogado_id" class="form-label">Advogado</label>
                            <select id="advogado_id" name="advogado_id" required class="form-select @error('advogado_id') is-invalid @enderror">
                                <option value="">Escolha...</option>
                                @foreach ($advogados as $advogado)
                                    <option value="{{ $advogado->id }}" @selected(old('advogado_id') == $advogado->id)>
                                        {{ $advogado->nome }}{{ $advogado->oab ? ' — OAB ' . $advogado->oab : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('advogado_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            @if ($advogados->isEmpty())
                                <div class="form-text text-danger">
                                    Nenhum advogado ativo. <a href="{{ route('advogados.index') }}">Cadastre um advogado</a>.
                                </div>
                            @endif
                        </div>
                        <div class="col-md-5">
                            <label for="data_hora" class="form-label">Data e hora</label>
                            <input type="datetime-local" id="data_hora" name="data_hora" required step="300"
                                class="form-control @error('data_hora') is-invalid @enderror" value="{{ old('data_hora') }}">
                            @error('data_hora') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    @include('atendimentos._modalidade', ['atendimento' => null])

                    <div class="mb-3">
                        <label for="assunto" class="form-label">Assunto</label>
                        <textarea id="assunto" name="assunto" rows="3" required maxlength="2000"
                            class="form-control @error('assunto') is-invalid @enderror">{{ old('assunto') }}</textarea>
                        @error('assunto') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <div class="form-text">O associado vê o assunto no painel dele.</div>
                    </div>
                </div>

                <div class="card-footer bg-white d-flex justify-content-between">
                    <a href="{{ route('atendimentos.index') }}" class="btn btn-outline-secondary">Cancelar</a>
                    <button class="btn btn-primary">Marcar atendimento</button>
                </div>
            </form>

            <script>
                // Mostra os campos do dependente só quando "Um dependente" está marcado
                (function () {
                    const campos = document.getElementById('campos-dependente');
                    const atualizar = () => {
                        campos.style.display = document.getElementById('para-dependente').checked ? '' : 'none';
                    };
                    document.querySelectorAll('input[name="para"]').forEach((r) => r.addEventListener('change', atualizar));
                    atualizar();
                })();
            </script>
        @endif
    </div>
@endsection
