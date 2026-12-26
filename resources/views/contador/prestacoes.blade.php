@extends('contador._layout')
@section('contador')
    <table class="table table-sm small"><thead class="table-light"><tr><th>Competência</th><th>Situação</th><th>Atualizada em</th></tr></thead><tbody>
        @forelse ($prestacoes as $p)
            <tr><td>{{ \Carbon\Carbon::parse($p->competencia)->format('m/Y') }}</td><td>{{ method_exists($p, 'statusDescricao') ? $p->statusDescricao() : $p->status }}</td><td>{{ $p->updated_at?->format('d/m/Y') }}</td></tr>
        @empty<tr><td colspan="3" class="text-muted">Nenhuma prestação de contas.</td></tr>@endforelse
    </tbody></table>
@endsection
