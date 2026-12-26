@extends('financeiro.components.layout')

@section('financeiro-content-header')
    Formas de pagamento
@endsection

@section('financeiro-content')
    <p class="text-muted small">As formas aparecem no cadastro das contas a pagar e a receber. Uma forma já usada não se apaga: desative-a.
        "Cartão de crédito" lança a compra na fatura do cartão (cadastre os cartões, como o VISA SICOOB, em Cartões de crédito).
        Na conta a pagar aparecem as formas de saída; na conta a receber, as de entrada.</p>

    <div class="card shadow-sm mb-3">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>Forma de pagamento</th><th>Usar em</th><th>Usada em</th><th>Ativa</th><th></th></tr></thead>
            <tbody>
            @foreach ($formas as $f)
                <tr>
                    <form method="POST" action="{{ route('financeiro.formas.update', $f) }}">@csrf @method('PUT')
                        <td><input name="nome" value="{{ $f->nome }}" class="form-control form-control-sm" required maxlength="80"></td>
                        <td><select name="uso" class="form-select form-select-sm">@foreach (\App\Models\FinanceiroFormaPagamento::USOS as $k => $v)<option value="{{ $k }}" @selected($f->uso === $k)>{{ $v }}</option>@endforeach</select></td>
                        <td class="small">{{ $f->lancamentos_count }} lançamento(s)</td>
                        <td><input type="checkbox" class="form-check-input" name="ativo" value="1" @checked($f->ativo)></td>
                        <td><button class="btn btn-sm btn-outline-primary">Salvar</button></td>
                    </form>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </div>

    <form method="POST" action="{{ route('financeiro.formas.store') }}" class="card card-body d-flex flex-row gap-2 align-items-end">@csrf
        <div class="flex-grow-1"><label class="form-label small mb-0">Nova forma de pagamento</label><input name="nome" class="form-control form-control-sm" placeholder="Ex.: Pix Cobrança, Vale..." required maxlength="80"></div>
        <div><label class="form-label small mb-0">Usar em</label><select name="uso" class="form-select form-select-sm">@foreach (\App\Models\FinanceiroFormaPagamento::USOS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        <button class="btn btn-sm btn-primary">Incluir</button>
    </form>
@endsection
