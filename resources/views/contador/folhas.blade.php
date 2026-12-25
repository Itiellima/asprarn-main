@extends('contador._layout')
@section('contador')
    <table class="table table-sm small"><thead class="table-light"><tr><th>Competência</th><th>Situação</th><th class="text-end">Descontos</th><th class="text-end">Bruto</th><th class="text-end">Retenção</th><th class="text-end">Líquido</th><th>Crédito em</th></tr></thead><tbody>
        @forelse ($folhas as $f)
            <tr><td>{{ \Carbon\Carbon::parse($f->competencia)->format('m/Y') }}</td><td>{{ $f->status }}</td><td class="text-end">{{ $f->qtd_descontos }}</td><td class="text-end">{{ number_format($f->valor_bruto, 2, ',', '.') }}</td><td class="text-end">{{ number_format($f->valor_retencao, 2, ',', '.') }}</td><td class="text-end">{{ number_format($f->valor_liquido, 2, ',', '.') }}</td><td>{{ $f->data_credito ? \Carbon\Carbon::parse($f->data_credito)->format('d/m/Y') : '' }}</td></tr>
        @empty<tr><td colspan="7" class="text-muted">Nenhuma folha importada.</td></tr>@endforelse
    </tbody></table>
@endsection
