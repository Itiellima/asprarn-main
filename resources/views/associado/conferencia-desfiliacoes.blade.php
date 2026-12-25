@extends('layouts.main')

@section('title', 'ASPRA-RN - Conferir desfiliações da carga inicial')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <h3 class="mb-1">Conferir desfiliações da carga inicial</h3>
        <p class="text-muted small mb-3">
            Na instalação, todo associado com a situação <strong>INATIVO</strong> foi marcado como desfiliado.
            Mas INATIVO também é usado para o militar da reserva ou reformado, que continua associado.
            Confira um por um: <strong>confirme</strong> quem de fato saiu da ASPRA ou <strong>mantenha no quadro</strong> quem continua associado
            (informando, se for o caso, que é da reserva ou reformado). Cada decisão fica na auditoria.
        </p>

        <div class="d-flex flex-wrap gap-3 mb-3">
            <span class="badge bg-warning text-dark fs-6">{{ $total }} a conferir</span>
            <span class="badge bg-light text-dark border fs-6">{{ $conferidos }} já conferidos</span>
        </div>

        <form class="input-group mb-3" style="max-width:520px">
            <input name="q" value="{{ request('q') }}" class="form-control" placeholder="Nome ou CPF">
            <button class="btn btn-primary">Buscar</button>
        </form>

        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light"><tr><th>Associado</th><th>Situações no cadastro</th><th>Data lançada</th><th style="min-width:420px">Decisão</th></tr></thead>
                    <tbody>
                        @forelse ($lista as $m)
                            @php $a = $m->associado; @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('associado.show', $a->id) }}" target="_blank">{{ $a->nome }}</a>
                                    <div class="small text-muted">CPF {{ $a->cpf }} @if ($a->situacao_militar)· {{ \App\Support\Opcoes::rotulo('situacao_militar', $a->situacao_militar) }}@endif</div>
                                </td>
                                <td class="small">{{ $a->situacoes->pluck('nome')->join(', ') ?: '—' }}</td>
                                <td class="small">{{ $m->data?->format('d/m/Y') }}</td>
                                <td>
                                    <div class="d-flex flex-wrap gap-2">
                                        <form action="{{ route('desfiliacoes.manter', $m) }}" method="POST" class="d-flex gap-1">
                                            @csrf
                                            <select name="situacao_militar" class="form-select form-select-sm w-auto">
                                                <option value="">Situação militar…</option>
                                                @foreach (\App\Support\Opcoes::de('situacao_militar') as $k => $v)
                                                    <option value="{{ $k }}" @selected($k === 'reserva' && !$a->situacao_militar)>{{ $v }}</option>
                                                @endforeach
                                            </select>
                                            <button class="btn btn-sm btn-success text-nowrap">Continua associado</button>
                                        </form>
                                        <form action="{{ route('desfiliacoes.confirmar', $m) }}" method="POST" class="d-flex gap-1"
                                            onsubmit="return confirm('Confirmar que {{ addslashes($a->nome) }} saiu da ASPRA?')">
                                            @csrf
                                            <select name="motivo" class="form-select form-select-sm w-auto">
                                                <option value="">Motivo (se souber)</option>
                                                @foreach (\App\Support\Opcoes::rotulos('motivo_desfiliacao') as $motivo)
                                                    <option>{{ $motivo }}</option>
                                                @endforeach
                                            </select>
                                            <button class="btn btn-sm btn-outline-danger text-nowrap">Saiu da ASPRA</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-4">Nada a conferir.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $lista->links('pagination::bootstrap-5') }}</div>
    </div>
@endsection
