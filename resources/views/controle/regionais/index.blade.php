@extends('layouts.main')

@section('title', 'ASPRA-RN - Regionais')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <h3 class="mb-1">Regionais</h3>
        <p class="text-muted small mb-3">
            Usuário vinculado a uma regional só enxerga os associados dela. A equipe da Sede, o admin e o presidente enxergam todas.
            O vínculo do usuário é feito em <a href="{{ route('usuarios.index') }}">Controle de Acesso</a>; o do associado, na ficha dele.
        </p>

        @if (session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
        @if (session('error')) <div class="alert alert-danger">{{ session('error') }}</div> @endif

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card shadow-sm">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Regional</th>
                                    <th>Cidade</th>
                                    <th>Abertura</th>
                                    <th class="text-center">Associados</th>
                                    <th class="text-center">Usuários</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($regionais as $regional)
                                    <tr class="{{ $regional->ativo ? '' : 'text-muted' }}">
                                        <td>
                                            {{ $regional->nome }}
                                            @if ($regional->sigla) <span class="text-muted small">({{ $regional->sigla }})</span> @endif
                                            @if ($regional->matriz) <span class="badge bg-primary">Sede</span> @endif
                                            @unless ($regional->ativo) <span class="badge bg-secondary">Inativa</span> @endunless
                                        </td>
                                        <td>{{ $regional->cidade ?: '—' }}</td>
                                        <td>{{ $regional->data_abertura?->format('d/m/Y') ?? '—' }}</td>
                                        <td class="text-center">
                                            <a href="{{ route('associado.index', ['regional' => $regional->id]) }}">{{ $regional->associados_count }}</a>
                                        </td>
                                        <td class="text-center">{{ $regional->usuarios_count }}</td>
                                        <td class="text-end text-nowrap">
                                            <a href="{{ route('regionais.edit', $regional) }}" class="btn btn-sm btn-outline-primary" title="Editar">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            @if (!$regional->matriz && $regional->associados_count === 0 && $regional->usuarios_count === 0)
                                                <form action="{{ route('regionais.destroy', $regional) }}" method="POST" class="d-inline"
                                                    onsubmit="return confirm('Apagar a regional {{ $regional->nome }}?')">
                                                    @csrf @method('DELETE')
                                                    <button class="btn btn-sm btn-outline-danger" title="Apagar"><i class="bi bi-trash"></i></button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($semRegional > 0)
                        <div class="card-footer small">
                            <i class="bi bi-info-circle me-1"></i>
                            <a href="{{ route('associado.index', ['regional' => 'sem']) }}">{{ $semRegional }} associado(s) ainda sem regional</a>.
                        </div>
                    @endif
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card shadow-sm">
                    <div class="card-header"><strong>Nova regional</strong></div>
                    <div class="card-body">
                        <form action="{{ route('regionais.store') }}" method="POST">
                            @csrf
                            @include('controle.regionais._form')
                            <button class="btn btn-primary w-100">Cadastrar</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
