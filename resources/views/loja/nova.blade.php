@extends('layouts.main')

@section('title', 'ASPRA-RN - Nova venda')

@section('content')
    @include('dashboard.layouts.nav-dashboard')
    <div class="container py-4" style="max-width: 1000px">
        @include('loja._menu')
        <form class="card shadow-sm mb-3"><div class="card-body row g-2 align-items-end">
            <div class="col-md-6"><label class="form-label small">Associado (CPF)</label><input name="cpf" class="form-control form-control-sm" value="{{ $cpfBuscado }}" placeholder="Digite o CPF e clique em Buscar"></div>
            <div class="col-md-2"><button class="btn btn-sm btn-outline-primary w-100">Buscar</button></div>
            <div class="col-md-4 small">@if ($associado)<i class="bi bi-person-check text-success"></i> <b>{{ $associado->nome }}</b>@elseif ($cpfBuscado)<span class="text-danger">CPF não encontrado: venda para não associado abaixo.</span>@else Sem CPF: venda para não associado.@endif</div>
        </div></form>

        <form method="POST" action="{{ route('loja.vender') }}" class="card shadow-sm">@csrf
            <div class="card-header" style="background:#0a499c;color:#fff">Itens e pagamento</div>
            <div class="card-body">
                @if ($associado)
                    <input type="hidden" name="associado_id" value="{{ $associado->id }}">
                @else
                    <div class="row g-2 mb-3">
                        <div class="col-md-5"><label class="form-label small">Nome do comprador (não associado)</label><input name="comprador_nome" class="form-control form-control-sm" maxlength="150" value="{{ old('comprador_nome') }}" required></div>
                        <div class="col-md-3"><label class="form-label small">CPF (opcional)</label><input name="comprador_cpf" class="form-control form-control-sm" maxlength="14" value="{{ old('comprador_cpf') }}"></div>
                        <div class="col-md-4"><label class="form-label small">Telefone (opcional)</label><input name="comprador_telefone" class="form-control form-control-sm" maxlength="30" value="{{ old('comprador_telefone') }}"></div>
                    </div>
                @endif
                <table class="table table-sm align-middle" id="itens">
                    <thead><tr><th>Produto</th><th style="width:90px">Qtd.</th><th>Personalização (opcional)</th></tr></thead>
                    <tbody>
                        @for ($i = 0; $i < 5; $i++)
                            <tr>
                                <td><select name="itens[{{ $i }}][produto_id]" class="form-select form-select-sm item-produto"><option value="">—</option>
                                    @foreach ($produtos as $p)<option value="{{ $p->id }}" data-preco="{{ $p->precoPara((bool) $associado) }}" data-parcelas="{{ $p->parcelas_max }}" @disabled(!$p->disponivel()) @selected(old("itens.$i.produto_id") == $p->id)>{{ $p->nome }} – R$ {{ number_format($p->precoPara((bool) $associado), 2, ',', '.') }}{{ $p->estoque !== null && !$p->sob_encomenda ? ' (estoque ' . $p->estoque . ')' : '' }}</option>@endforeach
                                </select></td>
                                <td><input name="itens[{{ $i }}][quantidade]" type="number" min="0" max="999" value="{{ old("itens.$i.quantidade", $i === 0 ? 1 : 0) }}" class="form-control form-control-sm item-qtd"></td>
                                <td><input name="itens[{{ $i }}][personalizacao]" class="form-control form-control-sm" maxlength="200" placeholder="Ex.: nome gravado"></td>
                            </tr>
                        @endfor
                    </tbody>
                </table>
                <div class="row g-2">
                    <div class="col-md-5"><label class="form-label small">Forma de pagamento</label><select name="forma" class="form-select form-select-sm" id="forma">
                        @foreach (\App\Models\Loja\Venda::FORMAS as $k => $n)<option value="{{ $k }}" @disabled(!$associado && !in_array($k, \App\Models\Loja\Venda::FORMAS_BALCAO, true)) @selected(old('forma') === $k)>{{ $n }}</option>@endforeach
                    </select></div>
                    <div class="col-md-3"><label class="form-label small">Parcelas (cartão)</label><select name="parcelas" class="form-select form-select-sm" id="parcelas">@for ($i = 1; $i <= 12; $i++)<option value="{{ $i }}">{{ $i }}x</option>@endfor</select></div>
                    <div class="col-md-4 text-end"><div class="small text-muted">Total</div><div class="fs-4 fw-bold" id="total">R$ 0,00</div><div class="small text-muted" id="parcela"></div></div>
                    <div class="col-12"><input name="observacao" class="form-control form-control-sm" maxlength="500" placeholder="Observação (opcional)"></div>
                </div>
                <div class="small text-muted mt-2">Dinheiro e maquininha entram como pagos na hora. Pix, boleto, cartão (link) e transferência geram a cobrança, que o associado paga pela Minha Página.</div>
            </div>
            <div class="card-footer text-end"><button class="btn btn-primary">Registrar venda</button></div>
        </form>
    </div>
    <script>
        (function () {
            const brl = (v) => v.toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'});
            function calcular() {
                let total = 0, max = 12;
                document.querySelectorAll('#itens tbody tr').forEach((tr) => {
                    const op = tr.querySelector('.item-produto').selectedOptions[0];
                    const q = parseInt(tr.querySelector('.item-qtd').value || 0, 10);
                    if (op && op.value && q > 0) { total += parseFloat(op.dataset.preco) * q; max = Math.min(max, parseInt(op.dataset.parcelas, 10)); }
                });
                const cartao = ['cartao', 'maquininha'].includes(document.getElementById('forma').value);
                const sel = document.getElementById('parcelas');
                [...sel.options].forEach((o) => { o.disabled = !cartao ? o.value !== '1' : parseInt(o.value, 10) > max; });
                if (sel.selectedOptions[0].disabled) sel.value = '1';
                document.getElementById('total').textContent = brl(total);
                const n = parseInt(sel.value, 10);
                document.getElementById('parcela').textContent = n > 1 ? n + 'x de ' + brl(total / n) : '';
            }
            document.querySelectorAll('select, input').forEach((e) => e.addEventListener('change', calcular));
            calcular();
        })();
    </script>
@endsection
