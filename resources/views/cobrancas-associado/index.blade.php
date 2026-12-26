@extends('layouts.main')

@section('title', 'ASPRA-RN - Minhas cobranças')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 980px">
        <h3 class="mb-1">Minhas cobranças</h3>
        <p class="text-muted small">Mensalidade social e outras cobranças da ASPRA. Clique em "Pagar" para ver o boleto, o Pix, o link do cartão ou os dados para transferência.</p>
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-primary text-white"><strong>Em aberto</strong></div>
            <ul class="list-group list-group-flush">
                @forelse ($abertas as $c)
                    <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                        <div><div class="fw-semibold">{{ $c->descricao }}</div><div class="small text-muted">Nº {{ $c->numero }} · vence em {{ $c->vencimento->format('d/m/Y') }}</div></div>
                        <div class="text-end"><div class="fw-semibold">R$ {{ number_format($c->valor, 2, ',', '.') }}</div>
                            <span class="badge bg-{{ $c->cor() }}">{{ $c->situacao() }}</span>
                            <a href="{{ route('minhas-cobrancas.show', $c) }}" class="btn btn-sm btn-success ms-1">Pagar</a></div>
                    </li>
                @empty
                    <li class="list-group-item text-muted small">Nenhuma cobrança em aberto. Obrigado!</li>
                @endforelse
            </ul>
        </div>
        <div class="card shadow-sm">
            <div class="card-header"><strong>Pagas</strong></div>
            <ul class="list-group list-group-flush small">
                @forelse ($pagas as $c)
                    <li class="list-group-item d-flex justify-content-between"><span>{{ $c->descricao }} <span class="text-muted">(Nº {{ $c->numero }})</span></span><span>paga em {{ $c->pago_em?->format('d/m/Y') }} · R$ {{ number_format($c->valor_pago ?? $c->valor, 2, ',', '.') }}</span></li>
                @empty
                    <li class="list-group-item text-muted">Nenhum pagamento por aqui ainda.</li>
                @endforelse
            </ul>
        </div>
    </div>
@endsection
