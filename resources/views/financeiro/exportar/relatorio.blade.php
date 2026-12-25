<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>ASPRA PM/RN – Relatório financeiro {{ $de->format('d/m/Y') }} a {{ $ate->format('d/m/Y') }}</title>
    <style>
        @page { size: A4; margin: 1.5cm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 10pt; color: #000; }
        h1 { font-size: 14pt; margin: 0; color: #0a499c; } h2 { font-size: 11pt; margin: 18px 0 6px; color: #0a499c; border-bottom: 1px solid #0a499c; }
        table { width: 100%; border-collapse: collapse; } th, td { border: 1px solid #999; padding: 3px 5px; } th { background: #e8eef7; text-align: left; }
        .num { text-align: right; white-space: nowrap; } .topo { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #0a499c; padding-bottom: 6px; }
        .rodape { margin-top: 20px; font-size: 8pt; color: #555; } @media print { .naoimprime { display: none; } }
    </style>
</head>
<body>
    @if ($imprimir)<div class="naoimprime" style="background:#fff3cd;padding:8px;margin-bottom:10px">Para guardar em PDF: Imprimir → destino "Salvar como PDF". <button onclick="window.print()">Imprimir</button></div>@endif
    <div class="topo"><div><h1>ASPRA PM/RN – Relatório financeiro</h1><div>Período: {{ $de->format('d/m/Y') }} a {{ $ate->format('d/m/Y') }}{{ $conta ? ' · Conta: ' . $conta->nome : '' }}</div></div><div>Gerado em {{ now()->format('d/m/Y H:i') }}</div></div>

    <h2>Resumo</h2>
    <table>
        <tr><th>Saldo inicial</th><td class="num">R$ {{ number_format($resumo['saldo_inicial'] ?? 0, 2, ',', '.') }}</td><th>Receitas recebidas</th><td class="num">R$ {{ number_format($resumo['receitas'] ?? 0, 2, ',', '.') }}</td></tr>
        <tr><th>Despesas pagas</th><td class="num">R$ {{ number_format($resumo['despesas'] ?? 0, 2, ',', '.') }}</td><th>Resultado</th><td class="num">R$ {{ number_format($resumo['resultado'] ?? 0, 2, ',', '.') }}</td></tr>
        <tr><th>Saldo final</th><td class="num" colspan="3">R$ {{ number_format($resumo['saldo_final'] ?? 0, 2, ',', '.') }}</td></tr>
    </table>

    @foreach (['receitas_por_categoria' => 'Receitas por categoria', 'despesas_por_categoria' => 'Despesas por categoria'] as $chave => $titulo)
        <h2>{{ $titulo }}</h2>
        <table><tr><th>Categoria</th><th class="num">Qtd.</th><th class="num">Total</th></tr>
            @forelse (($resumo[$chave] ?? []) as $cat => $v)<tr><td>{{ $cat }}</td><td class="num">{{ $v['qtd'] }}</td><td class="num">R$ {{ number_format($v['valor'], 2, ',', '.') }}</td></tr>@empty<tr><td colspan="3">—</td></tr>@endforelse
        </table>
    @endforeach

    <h2>Lançamentos pagos</h2>
    <table><tr><th>Data</th><th>Tipo</th><th>Categoria</th><th>Conta</th><th>Descrição</th><th class="num">Valor</th></tr>
        @forelse ($lancamentos as $l)
            <tr><td>{{ \Carbon\Carbon::parse($l['pagamento'] ?? $l['data'])->format('d/m/Y') }}</td><td>{{ $l['tipo'] === 'receita' ? 'Receita' : 'Despesa' }}</td><td>{{ $l['categoria'] }}</td><td>{{ $l['conta'] ?? '—' }}</td><td>{{ $l['descricao'] }}</td><td class="num">{{ $l['tipo'] === 'receita' ? '' : '-' }}R$ {{ number_format($l['valor'], 2, ',', '.') }}</td></tr>
        @empty<tr><td colspan="6">Nenhum lançamento pago no período.</td></tr>@endforelse
    </table>
    <div class="rodape">Associação dos Praças da Polícia Militar do RN – ASPRA PM/RN. Relatório gerado pelo sistema; sem CPF de associados.</div>
    @if ($imprimir)<script>window.addEventListener('load', () => setTimeout(() => window.print(), 400));</script>@endif
</body>
</html>
