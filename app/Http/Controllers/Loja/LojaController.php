<?php

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\Loja\Produto;
use App\Models\Loja\Venda;
use App\Services\Loja\LojaService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Loja da ASPRA (equipe): produtos e estoque, venda no balcão, cobranças e entregas */
class LojaController extends Controller
{
    public function __construct(private LojaService $loja) {}

    private function autorizar(Request $r): void
    {
        abort_unless($this->loja->podeVender($r->user()), 403, 'Só a Presidência e o Financeiro/Administrativo cuidam da loja.');
    }

    public function index(Request $r)
    {
        $this->autorizar($r);
        $vendas = Venda::with(['associado', 'itens', 'cobranca'])
            ->when($r->status, fn ($q, $s) => $q->where('status', $s))
            ->when($r->busca, function ($q, $b) {
                $q->where(fn ($w) => $w->where('numero', 'like', "%{$b}%")->orWhere('comprador_nome', 'like', "%{$b}%")
                    ->orWhereIn('associado_id', Associado::withoutGlobalScopes()->where('nome', 'like', "%{$b}%")->select('id')));
            })
            ->latest('id')->paginate(30)->withQueryString();
        $mes = now()->startOfMonth();

        return view('loja.index', [
            'vendas' => $vendas,
            'resumo' => [
                'mes' => (float) Venda::where('status', 'paga')->where('paga_em', '>=', $mes)->sum('total'),
                'pendentes' => Venda::where('status', 'pendente')->count(),
                'entregar' => Venda::where('status', 'paga')->whereNull('entregue_em')->count(),
                'estoque_baixo' => Produto::where('ativo', true)->where('sob_encomenda', false)->whereNotNull('estoque')->where('estoque', '<=', 3)->count(),
            ],
        ]);
    }

    public function produtos(Request $r)
    {
        $this->autorizar($r);

        return view('loja.produtos', ['produtos' => Produto::orderByDesc('ativo')->orderBy('categoria')->orderBy('nome')->get()]);
    }

    public function salvarProduto(Request $r, ?Produto $produto = null)
    {
        $this->autorizar($r);
        $d = $r->validate([
            'nome' => ['required', 'string', 'max:150'],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'categoria' => ['nullable', 'string', 'max:60'],
            'preco' => ['required', 'numeric', 'min:0.01', 'max:99999'],
            'preco_publico' => ['nullable', 'numeric', 'min:0.01', 'max:99999'],
            'estoque' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'parcelas_max' => ['required', 'integer', 'min:1', 'max:12'],
            'parcela_minima' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'foto' => ['nullable', 'image', 'max:3072'],
        ]);
        $d['parcela_minima'] = $d['parcela_minima'] ?? 0;
        foreach (['na_loja', 'sob_encomenda', 'ativo'] as $b) {
            $d[$b] = $r->boolean($b);
        }
        $fotoAntiga = null;
        if ($r->hasFile('foto')) {
            $d['foto'] = $r->file('foto')->store('loja', Produto::DISCO_FOTO);
            $fotoAntiga = $produto?->foto;
        } else {
            unset($d['foto']);
        }
        $produto && $produto->exists ? $produto->update($d) : Produto::create($d);
        // Só depois de gravar a nova, para o produto nunca ficar sem foto
        if ($fotoAntiga) {
            Storage::disk(Produto::DISCO_FOTO)->delete($fotoAntiga);
        }

        return back()->with('success', 'Produto salvo.');
    }

    public function nova(Request $r)
    {
        $this->autorizar($r);
        $associado = $r->associado ? Associado::withoutGlobalScopes()->find($r->associado) : null;
        if (!$associado && $r->cpf) {
            $associado = Associado::withoutGlobalScopes()->where('cpf', preg_replace('/\D/', '', $r->cpf))->first();
        }

        return view('loja.nova', [
            'associado' => $associado,
            'produtos' => Produto::where('ativo', true)->orderBy('nome')->get(),
            'cpfBuscado' => $r->cpf,
        ]);
    }

    public function vender(Request $r)
    {
        $this->autorizar($r);
        $d = $r->validate([
            'associado_id' => ['nullable', 'integer', 'exists:associados,id'],
            'comprador_nome' => ['nullable', 'required_without:associado_id', 'string', 'max:150'],
            'comprador_cpf' => ['nullable', 'string', 'max:14'],
            'comprador_telefone' => ['nullable', 'string', 'max:30'],
            'forma' => ['required', Rule::in(array_keys(Venda::FORMAS))],
            'parcelas' => ['nullable', 'integer', 'min:1', 'max:12'],
            'itens' => ['required', 'array'],
            'itens.*.produto_id' => ['nullable', 'integer'],
            'itens.*.quantidade' => ['nullable', 'integer', 'min:0', 'max:999'],
            'itens.*.personalizacao' => ['nullable', 'string', 'max:200'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ], ['comprador_nome.required_without' => 'Escolha o associado ou informe o nome do comprador.']);
        try {
            $v = $this->loja->vender($r->user(), $d + ['origem' => 'balcao']);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('loja.show', $v)->with('success', "Venda {$v->numero} registrada" . ($v->status === 'paga' ? ' e paga.' : '. A cobrança foi gerada e aparece na Minha Página do associado.'));
    }

    public function show(Request $r, Venda $venda)
    {
        $this->autorizar($r);

        return view('loja.show', ['v' => $venda->load(['itens', 'associado', 'cobranca', 'vendedor'])]);
    }

    public function cancelar(Request $r, Venda $venda)
    {
        $d = $r->validate(['motivo' => ['required', 'string', 'max:300']]);
        try {
            $this->loja->cancelar($r->user(), $venda, $d['motivo']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Venda cancelada; os produtos voltaram ao estoque.');
    }

    public function entregar(Request $r, Venda $venda)
    {
        try {
            $this->loja->entregar($r->user(), $venda);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Entrega registrada.');
    }
}
