@extends('financeiro.components.layout')

@section('financeiro-content-header')
    Exportar e importar (contador)
@endsection

@section('financeiro-content')

    <form method="GET" class="card mb-3" id="form-exportar">
        <div class="card-header bg-primary text-white"><strong>Exportar para o contador</strong></div>
        <div class="card-body row g-2 small">
            <div class="col-md-3"><label class="form-label">De</label><input type="date" name="de" class="form-control form-control-sm" value="{{ now()->subMonthNoOverflow()->startOfMonth()->toDateString() }}"></div>
            <div class="col-md-3"><label class="form-label">Até</label><input type="date" name="ate" class="form-control form-control-sm" value="{{ now()->subMonthNoOverflow()->endOfMonth()->toDateString() }}"></div>
            <div class="col-md-3"><label class="form-label">Conta (opcional)</label><select name="conta_id" class="form-select form-select-sm"><option value="">Todas</option>@foreach ($contas as $c)<option value="{{ $c->id }}">{{ $c->nome }}</option>@endforeach</select></div>
            <div class="col-md-3 d-flex align-items-end"><div class="form-check"><input type="hidden" name="nomes" value="0"><input class="form-check-input" type="checkbox" name="nomes" value="1" id="nomes" @checked($config->mostrar_nomes)><label class="form-check-label" for="nomes">Incluir nomes dos associados</label></div></div>
            <div class="col-12 d-flex flex-wrap gap-2 mt-2">
                @foreach (['pacote' => ['bi-file-zip', 'Pacote do mês (.zip com tudo)', 'btn-dark'], 'xlsx' => ['bi-file-earmark-excel', 'Excel (.xlsx)', 'btn-success'], 'csv' => ['bi-filetype-csv', 'CSV', 'btn-outline-success'], 'ofx' => ['bi-bank', 'OFX', 'btn-outline-primary'], 'pdf' => ['bi-file-earmark-pdf', 'Relatório (PDF)', 'btn-outline-danger']] as $f => [$ic, $rot, $cls])
                    <button type="submit" formaction="{{ route('financeiro.exportar.baixar', $f) }}" @if ($f === 'pdf') formtarget="_blank" @endif class="btn btn-sm {{ $cls }}"><i class="bi {{ $ic }}"></i> {{ $rot }}</button>
                @endforeach
            </div>
            <div class="text-muted">CPF nunca sai nas exportações. O relatório em PDF abre pronto para imprimir: escolha "Salvar como PDF". Cada exportação fica na auditoria.</div>
        </div>
    </form>

    <div class="card" id="importar">
        <div class="card-header"><strong>Importar planilha de lançamentos (Excel ou CSV)</strong></div>
        <div class="card-body small">
            <p class="mb-2">Colunas obrigatórias: <strong>data</strong>, <strong>descrição</strong>, <strong>valor</strong>. Opcionais: tipo (receita/despesa – sem ela, valor negativo é despesa), categoria, conta, situação (pago/pendente), vencimento. Para o extrato do banco, use <a href="{{ route('financeiro.ofx.index') }}">Importar extrato (OFX)</a>.</p>
            <p class="mb-2"><a href="{{ route('financeiro.importar-planilha.modelo') }}" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-excel"></i> Baixar modelo (.xlsx)</a> <span class="text-muted">Com as colunas prontas, um exemplo e as categorias e contas para escolher.</span></p>
            <form method="POST" action="{{ route('financeiro.importar-planilha.ler') }}" enctype="multipart/form-data" class="d-flex gap-2">@csrf
                <input type="file" name="arquivo" accept=".xlsx,.csv" class="form-control form-control-sm" required>
                <button class="btn btn-sm btn-primary text-nowrap">Ler planilha</button>
            </form>
            @if (isset($previa['linhas']))
                @php
                    $linhas = collect($previa['linhas']);
                    $repetidos = $linhas->where('repetido', true)->count();
                    $comAviso = $linhas->filter(fn ($l) => $l['avisos'] && !$l['repetido'])->count();
                    $semConta = $linhas->whereNull('conta_id')->count();
                    $soma = fn ($tipo) => 'R$ ' . number_format($linhas->where('tipo', $tipo)->sum('valor'), 2, ',', '.');
                @endphp
                <div class="alert alert-light border mt-3 mb-2">
                    <strong>{{ $linhas->count() }} lançamento(s) lido(s)</strong>: receitas {{ $soma('receita') }}, despesas {{ $soma('despesa') }}. Nada foi gravado ainda.
                    @if ($repetidos)<br><span class="text-danger">{{ $repetidos }} já {{ $repetidos === 1 ? 'está' : 'estão' }} no sistema e {{ $repetidos === 1 ? 'veio desmarcado' : 'vieram desmarcados' }}.</span>@endif
                    @if ($comAviso)<br>{{ $comAviso }} com aviso para conferir (coluna Avisos).@endif
                </div>
                @if ($previa['ignoradas'])
                    <details class="alert alert-warning mb-2" open>
                        <summary><strong>{{ count($previa['ignoradas']) }} linha(s) da planilha não {{ count($previa['ignoradas']) === 1 ? 'será importada' : 'serão importadas' }}</strong></summary>
                        <ul class="mb-0 mt-1">@foreach (array_slice($previa['ignoradas'], 0, 50) as $g)<li>Linha {{ $g['linha'] }}: {{ $g['motivo'] }}@if ($g['texto'] !== '') <span class="text-muted">({{ $g['texto'] }})</span>@endif</li>@endforeach
                            @if (count($previa['ignoradas']) > 50)<li>e mais {{ count($previa['ignoradas']) - 50 }}.</li>@endif</ul>
                    </details>
                @endif
                <form method="POST" action="{{ route('financeiro.importar-planilha.gravar') }}">@csrf
                    <input type="hidden" name="chave" value="{{ session('previa_planilha') }}">
                    <div class="table-responsive" style="max-height: 50vh"><table class="table table-sm small mb-2"><thead class="table-light"><tr><th><input type="checkbox" aria-label="Marcar todas" @checked(!$repetidos) onclick="document.querySelectorAll('.lin').forEach(c => c.checked = this.checked)"></th><th>Linha</th><th>Data</th><th>Tipo</th><th>Descrição</th><th>Categoria</th><th>Conta</th><th>Situação</th><th class="text-end">Valor</th><th>Avisos</th></tr></thead><tbody>
                        @foreach ($linhas as $i => $l)
                            <tr @class(['table-danger' => $l['repetido'], 'table-warning' => $l['avisos'] && !$l['repetido']])><td><input type="checkbox" class="lin" name="linhas[]" value="{{ $i }}" aria-label="Importar a linha {{ $l['linha'] }}" @checked(!$l['repetido'])></td><td>{{ $l['linha'] }}</td><td>{{ \Carbon\Carbon::parse($l['data'])->format('d/m/Y') }}</td><td>{{ $l['tipo'] }}</td><td>{{ $l['descricao'] }}</td><td>{{ $l['categoria'] ?: '—' }}</td><td>{{ $l['conta'] ?: '—' }}</td><td>{{ $l['situacao'] }}</td><td class="text-end">{{ number_format($l['valor'], 2, ',', '.') }}</td><td>{{ implode('; ', $l['avisos']) }}</td></tr>
                        @endforeach
                    </tbody></table></div>
                    @if ($semConta)
                        <div class="mb-2"><label class="form-label mb-0" for="conta_padrao">Conta para as {{ $semConta }} linha(s) sem conta</label>
                            <select name="conta_padrao" id="conta_padrao" class="form-select form-select-sm" style="max-width: 24rem"><option value="">Deixar sem conta</option>@foreach ($contas as $c)<option value="{{ $c->id }}">{{ $c->nome }}</option>@endforeach</select></div>
                    @endif
                    <button class="btn btn-sm btn-success">Importar as linhas marcadas</button>
                </form>
            @endif
        </div>
    </div>
@endsection
