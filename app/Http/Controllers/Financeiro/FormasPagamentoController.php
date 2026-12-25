<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\FinanceiroFormaPagamento;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Formas de pagamento das contas: a tesouraria inclui, renomeia e desativa (as que já foram usadas não se apagam) */
class FormasPagamentoController extends Controller
{
    public function index()
    {
        return view('financeiro.formas_pagamento.index', [
            'formas' => FinanceiroFormaPagamento::withCount(['lancamentos' => fn ($q) => $q])->orderBy('ordem')->orderBy('nome')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['nome' => 'required|string|max:80|unique:financeiro_formas_pagamento,nome', 'uso' => 'required|in:entrada,saida,ambas'],
            ['nome.unique' => 'Já existe uma forma de pagamento com este nome.']);
        $codigo = Str::slug($d['nome'], '_');
        while (FinanceiroFormaPagamento::where('codigo', $codigo)->exists()) {
            $codigo .= '_' . Str::lower(Str::random(3));
        }
        FinanceiroFormaPagamento::create(['nome' => $d['nome'], 'codigo' => $codigo, 'uso' => $d['uso'], 'ordem' => (int) FinanceiroFormaPagamento::max('ordem') + 10]);

        return back()->with('success', 'Forma de pagamento incluída.');
    }

    public function update(Request $request, FinanceiroFormaPagamento $forma)
    {
        $d = $request->validate(['nome' => 'required|string|max:80|unique:financeiro_formas_pagamento,nome,' . $forma->id, 'uso' => 'required|in:entrada,saida,ambas']);
        $forma->update(['nome' => $d['nome'], 'uso' => $forma->codigo === 'cartao_credito' ? 'ambas' : $d['uso'], 'ativo' => $request->boolean('ativo')]);

        return back()->with('success', 'Forma de pagamento atualizada.');
    }
}
