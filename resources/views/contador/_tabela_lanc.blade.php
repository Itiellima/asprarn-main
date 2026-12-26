<div class="table-responsive"><table class="table table-sm small">
    <thead class="table-light"><tr><th>Data</th><th>Tipo</th><th>Situação</th><th>Categoria</th><th>Conta</th><th>Descrição</th><th class="text-end">Valor</th></tr></thead>
    <tbody>
        @forelse ($linhas as $l)
            <tr><td>{{ $l['data'] ? \Carbon\Carbon::parse($l['data'])->format('d/m/Y') : '' }}</td><td>{{ $l['tipo'] === 'receita' ? 'Receita' : 'Despesa' }}</td><td>{{ $l['situacao'] }}</td><td>{{ $l['categoria'] }}</td><td>{{ $l['conta'] ?? '—' }}</td><td>{{ $l['descricao'] }}</td>
                <td class="text-end {{ $l['tipo'] === 'receita' ? 'text-success' : 'text-danger' }}">{{ number_format($l['valor'], 2, ',', '.') }}</td></tr>
        @empty<tr><td colspan="7" class="text-muted">Nada no período.</td></tr>@endforelse
    </tbody>
</table></div>
