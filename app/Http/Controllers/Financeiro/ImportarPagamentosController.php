<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Services\Financeiro\ImportacaoPagamentosService;
use Illuminate\Http\Request;

/**
 * Importação de mensalidades por CSV (admin e financeiro, ver routes/web/financeiro.php).
 * A leitura e a gravação ficam no ImportacaoPagamentosService.
 */
class ImportarPagamentosController extends Controller
{
    public function __construct(private ImportacaoPagamentosService $servico)
    {
    }

    public function index()
    {
        return view('importar-pagamentos.index');
    }

    /** Passo 1: lê o CSV e mostra as linhas para conferência */
    public function ler(Request $request)
    {
        $arquivo = $request->file('arquivo');

        if (!$arquivo) {
            return redirect()->back()->with('error', 'Nenhum arquivo selecionado.');
        }

        $dadosCsv = $this->servico->ler((string) file_get_contents($arquivo->getRealPath()));

        if ($dadosCsv === null) {
            return redirect()->back()->with('error', 'Não encontrei o cabeçalho do arquivo. A planilha precisa ter as colunas cpf, valor e mes_referencia.');
        }

        return view('importar-pagamentos.index', compact('dadosCsv'));
    }

    /** Passo 2: grava os pagamentos conferidos */
    public function processar(Request $request)
    {
        $request->validate([
            'data_pagamento' => 'nullable|date',
            'observacao' => 'nullable|string|max:255',
        ]);

        $linhas = json_decode((string) $request->input('dados'), true);

        if (!is_array($linhas) || empty($linhas)) {
            return redirect()->back()->with('error', 'Dados inválidos para processamento.');
        }

        try {
            $resultado = $this->servico->importar(
                $linhas,
                $request->user(),
                $request->input('data_pagamento') ?: now()->toDateString(),
                $request->input('observacao')
            );
        } catch (\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return redirect()->back()->with('error', 'Ocorreu um erro ao processar os pagamentos. Nenhum pagamento foi salvo.');
        }

        return redirect()->route('importar-pagamentos.index')->with([
            'success' => 'Pagamentos processados com sucesso.',
            'sucesso' => $resultado['sucesso'],
            'falhas' => count($resultado['falhas']),
            'falhasAgrupadas' => collect($resultado['falhas'])->groupBy('motivo')->map->all()->all(),
        ]);
    }
}
