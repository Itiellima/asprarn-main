@extends('layouts.main')

@section('title', 'ASPRA-RN - Agenda de atendimentos')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
            <div>
                <h3 class="mb-0">Agenda de atendimentos</h3>
                <span class="text-muted">Atendimentos com advogados · {{ \App\Models\Atendimento::DURACAO_MINUTOS }} min cada</span>
            </div>
            <a href="{{ route('atendimentos.create') }}" class="btn btn-primary">
                <i class="bi bi-plus-lg me-1"></i> Marcar atendimento
            </a>
        </div>

        {{-- Filtros --}}
        <form method="GET" class="card card-body shadow-sm mb-4">
            <div class="row g-2 align-items-end">
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="de">De</label>
                    <input type="date" id="de" name="de" class="form-control form-control-sm" value="{{ $de->format('Y-m-d') }}">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="ate">Até</label>
                    <input type="date" id="ate" name="ate" class="form-control form-control-sm" value="{{ $ate?->format('Y-m-d') }}">
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small mb-1" for="advogado_id">Advogado</label>
                    <select id="advogado_id" name="advogado_id" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach ($advogados as $advogado)
                            <option value="{{ $advogado->id }}" @selected(request('advogado_id') == $advogado->id)>
                                {{ $advogado->nome }}{{ $advogado->ativo ? '' : ' (inativo)' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="status">Status</label>
                    <select id="status" name="status" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        @foreach (\App\Models\Atendimento::STATUS as $valor => $nome)
                            <option value="{{ $valor }}" @selected(request('status') === $valor)>{{ $nome }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="modalidade">Modalidade</label>
                    <select id="modalidade" name="modalidade" class="form-select form-select-sm">
                        <option value="">Todas</option>
                        @foreach (\App\Models\Atendimento::MODALIDADES as $valor => $nome)
                            <option value="{{ $valor }}" @selected(request('modalidade') === $valor)>{{ $nome }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 d-flex gap-2 justify-content-end">
                    <a href="{{ route('atendimentos.index') }}" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-x-lg me-1"></i> Limpar
                    </a>
                    <button class="btn btn-sm btn-primary">
                        <i class="bi bi-funnel me-1"></i> Filtrar
                    </button>
                </div>
            </div>
        </form>

        {{-- Atrasados: abertos com horário passado --}}
        @if ($atrasados->isNotEmpty())
            <div class="card shadow-sm border-danger mb-4">
                <div class="card-header bg-danger text-white">
                    <i class="bi bi-clock me-1"></i>
                    Pendentes de fechar ({{ $atrasados->count() }}): registre concluído, faltou ou cancele
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <tbody>
                            @foreach ($atrasados as $atendimento)
                                @include('atendimentos._linha')
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Atendido</th>
                            <th>Advogado</th>
                            <th>Onde</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($atendimentos as $atendimento)
                            @include('atendimentos._linha')
                        @empty
                            <tr><td colspan="6" class="text-muted">Nenhum atendimento no período.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-3">{{ $atendimentos->links('pagination::bootstrap-5') }}</div>
    </div>
@endsection
