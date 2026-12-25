@extends('financeiro.components.layout')

@section('financeiro-content-header')
    Formas de pagamento
@endsection

@section('financeiro-content')
    <p class="text-muted small">As formas aparecem no cadastro das contas a pagar e a receber. Uma forma já usada não se apaga: desative-a.
        "Cartão de crédito" lança a compra na fatura do cartão.</p>

    <div class="card shadow-sm mb-3">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>Forma de pagamento</th><th>Usada em</th><th>Ativa</th><th></th></tr></thead>
            <tbody>
            @foreach ($formas as $f)
                <tr>
                    <form method="POST" action="{{ route('financeiro.formas.update', $f) }}">@csrf @method('PUT')
                        <td><input name="nome" value="{{ $f->nome }}" class="form-control form-control-sm" required maxlength="80"></td>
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
        <button class="btn btn-sm btn-primary">Incluir</button>
    </form>
@endsection
