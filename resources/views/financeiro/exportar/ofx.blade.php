@extends('financeiro.components.layout')

@section('financeiro-content-header')
    Importar extrato do banco (OFX)
@endsection

@section('financeiro-content')
    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('financeiro.ofx.ler') }}" enctype="multipart/form-data" class="card mb-3">@csrf
        <div class="card-body row g-2 small align-items-end">
            <div class="col-md-4"><label class="form-label">Conta bancária</label><select name="conta_id" class="form-select form-select-sm" required>@foreach ($contas as $c)<option value="{{ $c->id }}">{{ $c->nome }}{{ isset($historico[$c->id]) ? ' (importado até ' . \Carbon\Carbon::parse($historico[$c->id]->ate)->format('d/m/Y') . ')' : '' }}</option>@endforeach</select></div>
            <div class="col-md-5"><label class="form-label">Arquivo OFX do banco</label><input type="file" name="arquivo" accept=".ofx,.OFX" class="form-control form-control-sm" required></div>
            <div class="col-md-3"><button class="btn btn-sm btn-primary w-100">Ler extrato</button></div>
            <div class="col-12 text-muted">No site ou aplicativo do banco, exporte o extrato em OFX. O sistema mostra cada movimento e sugere a cobrança que ele paga (pelo número no Pix ou pelo nome e valor). Nada é gravado sem você confirmar, e o mesmo movimento nunca entra duas vezes.</div>
        </div>
    </form>

    @if ($previa)
        <form method="POST" action="{{ route('financeiro.ofx.gravar') }}">@csrf
            <input type="hidden" name="chave" value="{{ $chave }}">
            <div class="table-responsive"><table class="table table-sm small align-middle"><thead class="table-light"><tr><th>Data</th><th>Descrição no banco</th><th class="text-end">Valor</th><th>O que fazer</th></tr></thead><tbody>
                @foreach ($previa['transacoes'] as $t)
                    <tr class="{{ $t['ja_importada'] ? 'text-muted' : '' }}">
                        <td>{{ \Carbon\Carbon::parse($t['data'])->format('d/m/Y') }}</td><td>{{ $t['descricao'] }}</td>
                        <td class="text-end {{ $t['valor'] < 0 ? 'text-danger' : 'text-success' }}">{{ number_format($t['valor'], 2, ',', '.') }}</td>
                        <td>
                            @if ($t['ja_importada'])
                                já importado antes
                            @else
                                <div class="d-flex gap-1 flex-wrap">
                                    <select name="acao[{{ $t['fitid'] }}]" class="form-select form-select-sm w-auto">
                                        @if ($t['sugestao'])<option value="cobranca" selected>Baixar a cobrança {{ $t['sugestao']['numero'] }} ({{ $t['sugestao']['nome'] }} – {{ $t['sugestao']['motivo'] }})</option>@endif
                                        <option value="lancamento">Lançar como {{ $t['valor'] > 0 ? 'receita' : 'despesa' }} paga</option>
                                        <option value="ignorar" @selected(!$t['sugestao'])>Ignorar</option>
                                    </select>
                                    @if ($t['sugestao'])<input type="hidden" name="cobranca[{{ $t['fitid'] }}]" value="{{ $t['sugestao']['id'] }}">@endif
                                    <select name="categoria[{{ $t['fitid'] }}]" class="form-select form-select-sm w-auto"><option value="">categoria…</option>@foreach ($categorias->where('tipo', $t['valor'] > 0 ? 'receita' : 'despesa') as $c)<option value="{{ $c->id }}">{{ $c->nome }}</option>@endforeach</select>
                                </div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody></table></div>
            <button class="btn btn-success btn-sm">Gravar as escolhas</button>
        </form>
    @endif
@endsection
