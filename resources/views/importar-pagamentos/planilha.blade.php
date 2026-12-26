@extends('layouts.main')

@section('title', 'ASPRA-RN - Importar mensalidades da planilha')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4">
        <h3 class="mb-1">Importar mensalidades da planilha financeira antiga</h3>
        <p class="text-muted small">
            Traz só as <strong>mensalidades pagas por Pix</strong>, para saber quem pagou. As descontadas em folha vêm da
            <a href="{{ route('folhas.index') }}">folha de consignações</a> de cada mês (a planilha só tem o total por órgão).
            Despesas e outras receitas não são importadas.
            @if (\App\Support\InicioFinanceiro::data())
                Pagamentos de antes de <strong>{{ \App\Support\InicioFinanceiro::descricao() }}</strong> ficam só como histórico: não entram no financeiro.
            @endif
        </p>

        @if (!$lote)
            <form action="{{ route('importar-planilha.ler') }}" method="POST" enctype="multipart/form-data" class="card shadow-sm" style="max-width: 640px">
                @csrf
                <div class="card-body">
                    <label class="form-label">Planilha (.xlsm ou .xlsx) com a aba "Base de Dados"</label>
                    <input type="file" name="arquivo" accept=".xlsm,.xlsx" class="form-control" required>
                    <div class="form-text">Nada é gravado neste passo: na próxima tela você confere cada pagamento.</div>
                </div>
                <div class="card-footer text-end"><button class="btn btn-primary">Ler planilha</button></div>
            </form>
        @else
            @php
                $cont = collect($linhas)->countBy('situacao');
                $rotulos = ['exato' => ['Nome igual ao cadastro', 'success'], 'provavel' => ['Provável', 'info'], 'varios' => ['Mais de um possível', 'warning'], 'nao_encontrado' => ['Não encontrado', 'danger']];
            @endphp
            <div class="alert alert-light border small">
                <strong>{{ $arquivo }}</strong>: {{ count($linhas) }} mensalidade(s) por Pix.
                @foreach ($rotulos as $k => [$r, $c]) <span class="badge bg-{{ $c }}">{{ $cont[$k] ?? 0 }} {{ mb_strtolower($r) }}</span> @endforeach
                · Ignoradas: {{ $ignoradas['consignacoes'] }} total(is) de consignação por órgão e {{ $ignoradas['outras'] }} lançamento(s) que não são mensalidade.
            </div>
            <p class="small">Confira o associado de cada linha. <strong>Provável</strong> e <strong>mais de um</strong> merecem atenção; em <strong>não encontrado</strong>, digite o CPF ou deixe em branco para pular. O mês de referência é o do pagamento; mude se o Pix pagou outro mês.</p>

            <form action="{{ route('importar-planilha.gravar') }}" method="POST" onsubmit="return confirm('Gravar as mensalidades conferidas?')">
                @csrf
                <input type="hidden" name="lote" value="{{ $lote }}">
                <div class="card shadow-sm">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="table-light"><tr><th>Data</th><th>Valor</th><th>Nome na planilha</th><th>Situação</th><th style="min-width: 300px">Associado</th><th>Mês ref.</th></tr></thead>
                            <tbody>
                                @foreach ($linhas as $i => $l)
                                    <tr>
                                        <td class="text-nowrap">{{ \Carbon\Carbon::parse($l['data'])->format('d/m/Y') }}</td>
                                        <td class="text-nowrap">R$ {{ number_format($l['valor'], 2, ',', '.') }}</td>
                                        <td>{{ $l['nome'] ?: '—' }}</td>
                                        <td><span class="badge bg-{{ $rotulos[$l['situacao']][1] }}">{{ $rotulos[$l['situacao']][0] }}</span></td>
                                        <td>
                                            @if ($l['candidatos'])
                                                <select name="associado[{{ $i }}]" class="form-select form-select-sm">
                                                    <option value="">— não importar —</option>
                                                    @foreach ($l['candidatos'] as $c)
                                                        <option value="{{ $c['id'] }}" @selected(count($l['candidatos']) === 1)>{{ $c['nome'] }} (CPF final {{ $c['cpf_final'] }})</option>
                                                    @endforeach
                                                </select>
                                            @else
                                                <input name="cpf[{{ $i }}]" class="form-control form-control-sm" placeholder="CPF do associado (ou deixe em branco)">
                                            @endif
                                        </td>
                                        <td><input type="month" name="mes[{{ $i }}]" value="{{ $l['mes'] }}" class="form-control form-control-sm" style="width: 150px"></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="text-end mt-3">
                    <a href="{{ route('importar-planilha.index') }}" class="btn btn-outline-secondary">Cancelar</a>
                    <button class="btn btn-primary">Gravar mensalidades</button>
                </div>
            </form>
        @endif
    </div>
@endsection
