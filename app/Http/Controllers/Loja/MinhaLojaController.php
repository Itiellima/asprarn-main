<?php

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Models\Loja\Produto;
use App\Models\Loja\Venda;
use App\Services\Loja\LojaService;
use DomainException;
use Illuminate\Http\Request;

/** Loja na Minha Página: o associado compra e paga por Pix, boleto, cartão (parcelado) ou transferência */
class MinhaLojaController extends Controller
{
    public function __construct(private LojaService $loja) {}

    public function index(Request $r)
    {
        return view('loja.minha', [
            'produtos' => Produto::where('ativo', true)->where('na_loja', true)->orderBy('categoria')->orderBy('nome')->get(),
            'formas' => $this->loja->formasOnline(),
            'compras' => Venda::with(['itens', 'cobranca'])->where('associado_id', $r->user()->associado_id)->latest('id')->limit(20)->get(),
        ]);
    }

    public function comprar(Request $r, Produto $produto)
    {
        $d = $r->validate([
            'quantidade' => ['required', 'integer', 'min:1', 'max:20'],
            'forma' => ['required', 'string'],
            'parcelas' => ['nullable', 'integer', 'min:1', 'max:12'],
            'personalizacao' => ['nullable', 'string', 'max:200'],
        ]);
        try {
            $v = $this->loja->vender($r->user(), [
                'associado_id' => $r->user()->associado_id, 'forma' => $d['forma'], 'parcelas' => $d['parcelas'] ?? 1, 'origem' => 'loja',
                'itens' => [['produto_id' => $produto->id, 'quantidade' => $d['quantidade'], 'personalizacao' => $d['personalizacao'] ?? null]],
            ]);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $v->cobranca
            ? redirect()->route('minhas-cobrancas.show', $v->cobranca)->with('success', "Pedido {$v->numero} feito! Pague por aqui; quando o pagamento entrar, a ASPRA separa o seu produto.")
            : redirect()->route('minha-area.loja')->with('success', "Pedido {$v->numero} feito.");
    }

    public function cancelar(Request $r, Venda $venda)
    {
        abort_unless($venda->associado_id === $r->user()->associado_id, 404);
        try {
            $this->loja->cancelar($r->user(), $venda, 'Cancelado pelo associado na Minha Página');
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pedido cancelado.');
    }
}
