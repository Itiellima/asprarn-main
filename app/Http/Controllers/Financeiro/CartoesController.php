<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\FinanceiroCartao;
use App\Models\FinanceiroContaBancaria;
use App\Models\FinanceiroFatura;
use App\Services\Financeiro\CartaoService;
use DomainException;
use Illuminate\Http\Request;

/** Cartões de crédito da ASPRA e suas faturas */
class CartoesController extends Controller
{
    public function __construct(private CartaoService $servico)
    {
    }

    public function index()
    {
        $cartoes = FinanceiroCartao::with('contaPagamento')->orderByDesc('ativo')->orderBy('nome')->get();
        $faturas = FinanceiroFatura::with('cartao')->withSum(['lancamentos as total' => fn ($q) => $q->where('situacao', '!=', 'cancelado')], 'valor')
            ->where(fn ($q) => $q->where('status', FinanceiroFatura::ABERTA)->orWhere('vencimento', '>=', now()->subMonths(6)))
            ->orderBy('vencimento')->get();

        return view('financeiro.cartoes.index', [
            'cartoes' => $cartoes,
            'faturas' => $faturas,
            'contas' => FinanceiroContaBancaria::orderBy('nome')->get(),
        ]);
    }

    public function store(Request $request)
    {
        FinanceiroCartao::create($this->validar($request) + ['ativo' => true]);

        return back()->with('success', 'Cartão cadastrado.');
    }

    public function update(Request $request, FinanceiroCartao $cartao)
    {
        $cartao->update($this->validar($request) + ['ativo' => $request->boolean('ativo')]);

        return back()->with('success', 'Cartão atualizado.');
    }

    public function fatura(FinanceiroFatura $fatura)
    {
        $fatura->load(['cartao', 'conta', 'lancamentos' => fn ($q) => $q->orderBy('data_lancamento')->orderBy('id'), 'lancamentos.categoria']);

        return view('financeiro.cartoes.fatura', ['fatura' => $fatura, 'contas' => FinanceiroContaBancaria::orderBy('nome')->get()]);
    }

    public function pagar(Request $request, FinanceiroFatura $fatura)
    {
        $d = $request->validate(['data_pagamento' => 'required|date', 'conta_id' => 'nullable|exists:financeiro_contas_bancarias,id'],
            ['data_pagamento.required' => 'Informe a data do pagamento da fatura.']);

        return $this->executar(fn () => $this->servico->pagarFatura($fatura, $d['data_pagamento'], $d['conta_id'] ?? null), 'Fatura paga. As despesas dela foram baixadas.');
    }

    public function reabrir(FinanceiroFatura $fatura)
    {
        return $this->executar(fn () => $this->servico->reabrirFatura($fatura), 'Pagamento da fatura desfeito.');
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'nome' => 'required|string|max:120',
            'bandeira' => 'nullable|string|max:30',
            'final' => ['required', 'digits:4'],
            'titular' => 'nullable|string|max:120',
            'dia_fechamento' => 'required|integer|min:1|max:31',
            'dia_vencimento' => 'required|integer|min:1|max:31',
            'limite' => 'nullable|numeric|min:0',
            'conta_pagamento_id' => 'nullable|exists:financeiro_contas_bancarias,id',
        ], ['final.digits' => 'Informe só os 4 últimos dígitos do cartão (nunca o número inteiro).']);
    }

    private function executar(callable $acao, string $ok)
    {
        try {
            $acao();
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $ok);
    }
}
