{{-- Plano do associado: escolhido pela secretaria/financeiro; vale para os convênios por plano e para a folha --}}
@php
    $planosLista = \App\Models\Plano::orderBy('nome')->get(['id', 'nome', 'preco']);
    $historico = \Illuminate\Support\Facades\DB::table('associado_plano')->join('planos', 'planos.id', '=', 'associado_plano.plano_id')
        ->where('associado_plano.associado_id', $associado->id)->orderByDesc('associado_plano.data_inicio')->orderByDesc('associado_plano.id')
        ->get(['associado_plano.*', 'planos.nome']);
    $atual = $associado->planoAtual();
@endphp
<div class="card shadow-sm mt-4" id="plano-do-associado">
    <div class="card-header bg-primary text-white"><strong><i class="bi bi-card-checklist"></i> Plano do associado</strong></div>
    <div class="card-body">
        <p class="mb-2">Plano em vigor: @if ($atual)<b>{{ $atual->nome }}</b> <span class="text-muted">desde {{ \Illuminate\Support\Carbon::parse($atual->pivot->data_inicio)->format('d/m/Y') }}{{ $atual->pivot->data_fim ? ' até ' . \Illuminate\Support\Carbon::parse($atual->pivot->data_fim)->format('d/m/Y') : '' }}</span>@else<span class="text-muted">nenhum</span>@endif</p>
        @if ($planosLista->isEmpty())
            <div class="alert alert-warning small mb-0">Nenhum plano cadastrado. Cadastre em Financeiro → Planos.</div>
        @else
            <form method="POST" action="{{ route('associado.plano.store', $associado->id) }}" class="row g-2 align-items-end">@csrf
                <div class="col-md-5"><label class="form-label small mb-0">{{ $atual ? 'Trocar para o plano' : 'Plano' }}</label>
                    <select name="plano_id" class="form-select form-select-sm" required><option value="">Escolha…</option>
                        @foreach ($planosLista as $p)<option value="{{ $p->id }}">{{ $p->nome }}{{ $p->preco ? ' – R$ ' . number_format((float) $p->preco, 2, ',', '.') : '' }}</option>@endforeach</select></div>
                <div class="col-md-3"><label class="form-label small mb-0">Início</label><input type="date" name="data_inicio" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                <div class="col-md-2"><label class="form-label small mb-0">Fim (opcional)</label><input type="date" name="data_fim" class="form-control form-control-sm"></div>
                <div class="col-md-2"><button class="btn btn-primary btn-sm w-100">Salvar plano</button></div>
                <div class="col-12 form-text">Um plano por vez: ao escolher outro, o anterior vale até a véspera do início do novo. Fica registrado na auditoria.</div>
            </form>
        @endif
        @if ($historico->isNotEmpty())
            <table class="table table-sm small mt-3 mb-0">
                <thead class="table-light"><tr><th>Plano</th><th>Início</th><th>Fim</th><th>Situação</th><th></th></tr></thead>
                <tbody>
                @foreach ($historico as $h)
                    @php $vale = $h->ativo && (!$h->data_fim || $h->data_fim >= now()->toDateString()); $futuro = $vale && $h->data_inicio > now()->toDateString(); @endphp
                    <tr>
                        <td>{{ $h->nome }}</td>
                        <td>{{ $h->data_inicio ? \Illuminate\Support\Carbon::parse($h->data_inicio)->format('d/m/Y') : '—' }}</td>
                        <td>{{ $h->data_fim ? \Illuminate\Support\Carbon::parse($h->data_fim)->format('d/m/Y') : '—' }}</td>
                        <td>@if ($futuro)<span class="badge bg-info text-dark">ainda vai começar</span>@elseif ($vale)<span class="badge bg-success">em vigor</span>@else<span class="badge bg-secondary">encerrado</span>@endif</td>
                        <td class="text-end">@if ($vale)<form method="POST" action="{{ route('associado.plano.encerrar', [$associado->id, $h->id]) }}" onsubmit="return confirm('{{ $futuro ? 'Cancelar' : 'Encerrar hoje' }} o plano {{ addslashes($h->nome) }}?')">@csrf<button class="btn btn-link btn-sm text-danger p-0">{{ $futuro ? 'cancelar' : 'encerrar hoje' }}</button></form>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
