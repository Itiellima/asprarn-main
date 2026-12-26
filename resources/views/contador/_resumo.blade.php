<div class="row g-2 mb-3">
    @foreach (['saldo_inicial' => 'Saldo inicial', 'receitas' => 'Receitas recebidas', 'despesas' => 'Despesas pagas', 'resultado' => 'Resultado', 'saldo_final' => 'Saldo final'] as $k => $r)
        <div class="col"><div class="card card-body py-2 small"><div class="text-muted">{{ $r }}</div><div class="fw-semibold">R$ {{ number_format($resumo[$k] ?? 0, 2, ',', '.') }}</div></div></div>
    @endforeach
</div>
