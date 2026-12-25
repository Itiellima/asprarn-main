@extends('financeiro.components.layout')

@section('financeiro-content-header')
    Cartões de crédito
@endsection

@section('financeiro-content')
    @php $real = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.'); @endphp

    <p class="text-muted small">Cada compra no cartão (à vista ou parcelada) é lançada em <b>A pagar</b> ou <b>Lançamentos</b>, escolhendo a forma
        "Cartão de crédito". Ela entra na fatura do mês certo. Ao pagar a fatura, todas as despesas dela são baixadas.
        Guarde só os 4 últimos dígitos do cartão.</p>

    <div class="row g-3 mb-4">
        @forelse ($cartoes as $c)
            @php $uso = $c->emUso(); @endphp
            <div class="col-md-6">
                <div class="card shadow-sm h-100 {{ $c->ativo ? '' : 'opacity-50' }}">
                    <div class="card-header text-white d-flex justify-content-between" style="background:#0a499c">
                        <span><i class="bi bi-credit-card"></i> {{ $c->nome }}</span><span>•••• {{ $c->final }}</span></div>
                    <div class="card-body small">
                        <div>Fecha dia <b>{{ $c->dia_fechamento }}</b> · vence dia <b>{{ $c->dia_vencimento }}</b>{{ $c->bandeira ? ' · ' . $c->bandeira : '' }}</div>
                        <div>Fatura paga pela conta: <b>{{ $c->contaPagamento?->nome ?? '—' }}</b></div>
                        @if ($c->limite)
                            <div class="mt-2">Limite em uso: {{ $real($uso) }} de {{ $real($c->limite) }}</div>
                            <div class="progress" style="height:6px"><div class="progress-bar {{ $uso > $c->limite ? 'bg-danger' : '' }}" style="width: {{ min(100, $c->limite > 0 ? $uso / $c->limite * 100 : 0) }}%"></div></div>
                        @else
                            <div class="mt-2">Em aberto: {{ $real($uso) }}</div>
                        @endif
                        <details class="mt-2"><summary>Alterar cartão</summary>
                            <form method="POST" action="{{ route('financeiro.cartoes.update', $c) }}" class="row g-1 mt-1">@csrf @method('PUT')
                                @include('financeiro.cartoes._campos', ['c' => $c])
                                <div class="col-12 form-check ms-1"><input type="checkbox" class="form-check-input" name="ativo" value="1" id="at{{ $c->id }}" @checked($c->ativo)><label class="form-check-label" for="at{{ $c->id }}">Ativo</label></div>
                                <div class="col-12"><button class="btn btn-sm btn-primary">Salvar</button></div>
                            </form>
                        </details>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12"><div class="alert alert-info mb-0">Nenhum cartão cadastrado.</div></div>
        @endforelse
    </div>

    <details class="card mb-4" @if ($errors->any()) open @endif><summary class="card-header fw-semibold" style="cursor:pointer"><i class="bi bi-plus-lg"></i> Cadastrar cartão</summary>
        <div class="card-body">
            <form method="POST" action="{{ route('financeiro.cartoes.store') }}" class="row g-2">@csrf
                @include('financeiro.cartoes._campos', ['c' => null])
                <div class="col-12"><button class="btn btn-sm btn-primary">Cadastrar</button></div>
            </form>
        </div>
    </details>

    <div class="card shadow-sm">
        <div class="card-header fw-semibold">Faturas</div>
        <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Cartão</th><th>Fatura</th><th>Fecha</th><th>Vence</th><th class="text-end">Total</th><th>Situação</th><th></th></tr></thead>
            <tbody>
            @forelse ($faturas as $f)
                @php [$sit, $cor] = $f->situacao(); @endphp
                <tr>
                    <td>{{ $f->cartao->nome }} •••• {{ $f->cartao->final }}</td>
                    <td>{{ $f->titulo() }}</td>
                    <td>{{ $f->fechamento->format('d/m/Y') }}</td>
                    <td>{{ $f->vencimento->format('d/m/Y') }}</td>
                    <td class="text-end">{{ $real($f->total) }}</td>
                    <td><span class="badge text-bg-{{ $cor }}">{{ $sit }}</span></td>
                    <td><a href="{{ route('financeiro.cartoes.fatura', $f) }}" class="btn btn-sm btn-outline-primary">Abrir</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-muted text-center py-3">Nenhuma fatura ainda.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
@endsection
