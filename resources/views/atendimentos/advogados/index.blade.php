@extends('layouts.main')

@section('title', 'ASPRA-RN - Advogados')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <h3 class="mb-3">Advogados</h3>

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card shadow-sm">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Nome</th>
                                    <th>OAB</th>
                                    <th>Contato</th>
                                    <th class="text-center">Atendimentos</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($advogados as $advogado)
                                    <tr class="{{ $advogado->ativo ? '' : 'text-muted' }}">
                                        <td>
                                            {{ $advogado->nome }}
                                            @unless ($advogado->ativo) <span class="badge bg-secondary">Inativo</span> @endunless
                                        </td>
                                        <td>{{ $advogado->oab ?: '—' }}</td>
                                        <td class="small">
                                            {{ $advogado->telefone ?: '' }}
                                            @if ($advogado->email) <br>{{ $advogado->email }} @endif
                                            @if (!$advogado->telefone && !$advogado->email) — @endif
                                        </td>
                                        <td class="text-center">{{ $advogado->atendimentos_count }}</td>
                                        <td class="text-end text-nowrap">
                                            <a href="{{ route('advogados.edit', $advogado) }}" class="btn btn-sm btn-outline-primary" title="Editar">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            @if ($advogado->atendimentos_count === 0)
                                                <form method="POST" action="{{ route('advogados.destroy', $advogado) }}" class="d-inline"
                                                    onsubmit="return confirm(@js('Excluir ' . $advogado->nome . '?'))">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="btn btn-sm btn-outline-danger" title="Excluir"><i class="bi bi-trash"></i></button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-muted">Nenhum advogado cadastrado.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <p class="small text-muted mt-2">
                    Advogado com atendimentos não pode ser excluído: desative-o para que não apareça em novas marcações.
                </p>
            </div>

            <div class="col-lg-5">
                <div class="card shadow-sm">
                    <div class="card-header bg-primary text-white">Novo advogado</div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('advogados.store') }}">
                            @csrf
                            @include('atendimentos.advogados._form')
                            <button class="btn btn-primary w-100 mt-3">Cadastrar</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
