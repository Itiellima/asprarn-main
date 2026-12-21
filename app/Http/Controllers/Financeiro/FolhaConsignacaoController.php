<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\FinanceiroContaBancaria;
use App\Models\FolhaConsignacao;
use App\Services\Consignacao\FolhaConsignacaoService;
use DomainException;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Folha de consignações do governo: importar, conferir, confirmar ou cancelar.
 * Presidente, admin e financeiro.
 */
class FolhaConsignacaoController extends Controller
{
    public function index()
    {
        $folhas = FolhaConsignacao::with(['importador:id,name', 'confirmador:id,name'])
            ->orderByDesc('competencia')
            ->orderByDesc('id')
            ->paginate(24);

        // Evolução dos últimos 12 meses confirmados (quantos descontos e quanto entrou)
        $evolucao = FolhaConsignacao::where('status', FolhaConsignacao::CONFIRMADA)
            ->orderByDesc('competencia')->limit(12)->get()->reverse()->values();

        return view('financeiro.folhas.index', compact('folhas', 'evolucao'));
    }

    public function create()
    {
        return view('financeiro.folhas.create');
    }

    public function store(Request $request, FolhaConsignacaoService $servico)
    {
        // A planilha do mês inteiro leva alguns segundos para ler e ligar aos cadastros
        set_time_limit(120);

        // 10 MB: o limite de upload do PHP no container (docker/php.ini)
        $request->validate([
            'detalhada' => ['required', 'file', 'max:10240', 'mimes:xlsx,csv,txt'],
            'resumo' => ['nullable', 'file', 'max:5120', 'mimes:xlsx,csv,txt'],
            'observacao' => ['nullable', 'string', 'max:1000'],
        ], [
            'detalhada.required' => 'Envie a planilha detalhada da folha (relatorio_pagamento_...).',
            'detalhada.mimes' => 'A planilha precisa estar em Excel (.xlsx) ou CSV.',
            'detalhada.max' => 'A planilha detalhada pode ter no máximo 10 MB.',
            'resumo.mimes' => 'O resumo precisa estar em Excel (.xlsx) ou CSV.',
        ]);

        try {
            $resultado = $servico->importar($request->file('detalhada'), $request->file('resumo'), $request->user(), $request->input('observacao'));
        } catch (DomainException|RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('folhas.show', $resultado['folha'])
            ->with('success', 'Folha importada. Confira os pontos abaixo antes de confirmar.')
            ->with('avisos', $resultado['avisos']);
    }

    public function show(FolhaConsignacao $folha, FolhaConsignacaoService $servico)
    {
        $folha->load(['importador:id,name', 'confirmador:id,name', 'conta:id,nome']);

        return view('financeiro.folhas.show', [
            'folha' => $folha,
            'c' => $servico->conciliacao($folha),
            'contas' => FinanceiroContaBancaria::orderBy('nome')->get(['id', 'nome', 'banco']),
        ]);
    }

    public function confirmar(Request $request, FolhaConsignacao $folha, FolhaConsignacaoService $servico)
    {
        $dados = $request->validate([
            'data_credito' => ['required', 'date'],
            'conta_id' => ['nullable', 'integer', 'exists:financeiro_contas_bancarias,id'],
            'retencao' => ['nullable', 'string', 'max:20'],
        ], [
            'data_credito.required' => 'Informe a data em que o governo creditou o valor.',
        ]);

        $retencao = null;
        if (filled($dados['retencao'] ?? null)) {
            $texto = str_replace(['R$', ' ', '.'], '', $dados['retencao']);
            $retencao = is_numeric(str_replace(',', '.', $texto)) ? (float) str_replace(',', '.', $texto) : null;
            if ($retencao === null || $retencao < 0) {
                return back()->with('error', 'Valor da retenção inválido.');
            }
        }

        // Gera um pagamento por associado (mais de mil num mês): pode levar alguns segundos
        set_time_limit(120);

        try {
            $r = $servico->confirmar($folha, $request->user(), $dados['data_credito'], $dados['conta_id'] ?? null, $retencao);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $msg = "Folha confirmada: {$r['pagamentos']} pagamento(s) lançado(s)";
        if ($r['ja_registrados'] > 0) {
            $msg .= ", {$r['ja_registrados']} já estavam registrados e foram mantidos";
        }
        if ($r['sem_cadastro'] > 0) {
            $msg .= '; R$ ' . number_format($r['sem_cadastro'], 2, ',', '.') . ' de CPFs sem cadastro lançados numa receita à parte';
        }

        if (!empty($r['historico'])) {
            $msg .= '. Competência anterior ao início do financeiro no sistema (' . \App\Support\InicioFinanceiro::descricao()
                . '): ficou registrado só quem pagou, sem lançamentos no financeiro';
        }

        return back()->with('success', $msg . '.');
    }

    public function destroy(FolhaConsignacao $folha, FolhaConsignacaoService $servico)
    {
        try {
            $servico->cancelar($folha);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('folhas.index')->with('success', "Folha de {$folha->competenciaDescricao()} cancelada.");
    }
}
