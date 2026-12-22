{{-- Lista de descontos da folha (itens), com link para a ficha quando há cadastro --}}
<div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead class="table-light">
            <tr><th>Nome na folha</th><th>CPF</th><th>Matrícula</th><th>Situação na folha</th>@if ($comValor)<th class="text-end">Valor</th>@endif</tr>
        </thead>
        <tbody>
            @forelse ($linhas as $item)
                <tr>
                    <td>
                        @if ($item->associado_id && auth()->user()->hasAnyRole(['presidente', 'admin', 'moderador']))
                            <a href="{{ route('associado.show', $item->associado_id) }}">{{ $item->nome }}</a>
                        @elseif ($item->associado_id)
                            {{ $item->nome }}
                        @else
                            {{ $item->nome }} <span class="badge bg-light text-dark border">sem cadastro</span>
                        @endif
                    </td>
                    <td>{{ $item->cpfMascarado() }}</td>
                    <td>{{ $item->matricula }}</td>
                    <td class="small">{{ $item->situacao_folha }}</td>
                    @if ($comValor)<td class="text-end">R$ {{ number_format((float) $item->valor, 2, ',', '.') }}</td>@endif
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted text-center">Nenhum.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if ($total > $linhas->count())
    <div class="card-footer small text-muted">Mostrando {{ $linhas->count() }} de {{ $total }}.</div>
@endif
