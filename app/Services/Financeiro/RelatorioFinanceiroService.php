<?php

namespace App\Services\Financeiro;

use App\Models\FinanceiroLancamento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Relatórios do financeiro: resultado do período por categoria (DRE simplificado),
 * fluxo de caixa previsto x realizado e o resumo usado na prestação de contas.
 *
 * Realizado = lançamentos pagos, pela data de pagamento (o mesmo critério do saldo e do extrato).
 * Previsto = lançamentos não cancelados, pela data de vencimento (ou de lançamento, sem vencimento).
 * Transferências entre contas não entram em receitas nem despesas.
 */
class RelatorioFinanceiroService
{
    public function __construct(private LancamentoService $lancamentos)
    {
    }

    /**
     * Resumo do período (é a "fotografia" guardada na prestação de contas).
     */
    public function resumo(Carbon $de, Carbon $ate): array
    {
        $pagos = FinanceiroLancamento::pagos()
            ->with('conta:id,nome')
            ->whereIn('tipo', ['receita', 'despesa'])
            ->whereDate('data_pagamento', '>=', $de->toDateString())
            ->whereDate('data_pagamento', '<=', $ate->toDateString())
            ->get(['id', 'tipo', 'valor', 'categoria_nome', 'conta_id', 'data_pagamento']);

        $porCategoria = fn (string $tipo) => $pagos->where('tipo', $tipo)
            ->groupBy(fn ($l) => $l->categoria_nome ?: 'Sem categoria')
            ->map(fn ($g) => ['valor' => round((float) $g->sum('valor'), 2), 'qtd' => $g->count()])
            ->sortByDesc('valor')
            ->all();

        $receitas = round((float) $pagos->where('tipo', 'receita')->sum('valor'), 2);
        $despesas = round((float) $pagos->where('tipo', 'despesa')->sum('valor'), 2);
        $saldoInicial = round($this->lancamentos->saldo(null, $de->copy()->subDay()), 2);

        $porConta = $pagos->groupBy(fn ($l) => $l->conta?->nome ?? 'Sem conta informada')
            ->map(fn ($g) => [
                'entradas' => round((float) $g->where('tipo', 'receita')->sum('valor'), 2),
                'saidas' => round((float) $g->where('tipo', 'despesa')->sum('valor'), 2),
            ])->sortKeys()->all();

        $pendentes = FinanceiroLancamento::pendentes()
            ->whereIn('tipo', ['receita', 'despesa'])
            ->whereDate('data_vencimento', '<=', $ate->toDateString())
            ->get(['tipo', 'valor']);

        return [
            'periodo' => ['de' => $de->toDateString(), 'ate' => $ate->toDateString()],
            'saldo_inicial' => $saldoInicial,
            'receitas' => $receitas,
            'despesas' => $despesas,
            'resultado' => round($receitas - $despesas, 2),
            'saldo_final' => round($saldoInicial + $receitas - $despesas, 2),
            'receitas_por_categoria' => $porCategoria('receita'),
            'despesas_por_categoria' => $porCategoria('despesa'),
            'por_conta' => $porConta,
            'qtd_lancamentos' => $pagos->count(),
            'pendentes_ate_o_fim' => [
                'a_receber' => round((float) $pendentes->where('tipo', 'receita')->sum('valor'), 2),
                'a_pagar' => round((float) $pendentes->where('tipo', 'despesa')->sum('valor'), 2),
            ],
        ];
    }

    /** Código de conferência do resumo: muda se qualquer número mudar */
    public function hash(array $resumo): string
    {
        return hash('sha256', json_encode($this->ordenar($resumo), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * Fluxo de caixa do ano, mês a mês: realizado x previsto, com saldo acumulado.
     *
     * @return Collection<int, array>
     */
    public function fluxoDeCaixa(int $ano): Collection
    {
        $inicio = Carbon::create($ano, 1, 1);
        $fim = $inicio->copy()->endOfYear();

        $realizados = FinanceiroLancamento::pagos()
            ->whereIn('tipo', ['receita', 'despesa'])
            ->whereDate('data_pagamento', '>=', $inicio->toDateString())
            ->whereDate('data_pagamento', '<=', $fim->toDateString())
            ->get(['tipo', 'valor', 'data_pagamento']);

        $previstos = FinanceiroLancamento::query()
            ->where('situacao', '!=', 'cancelado')
            ->whereIn('tipo', ['receita', 'despesa'])
            ->get(['tipo', 'valor', 'data_vencimento', 'data_lancamento'])
            ->filter(function ($l) use ($ano) {
                $data = $l->data_vencimento ?? $l->data_lancamento;

                return $data && (int) $data->format('Y') === $ano;
            });

        $acumuladoReal = round($this->lancamentos->saldo(null, $inicio->copy()->subDay()), 2);
        $acumuladoPrev = $acumuladoReal;
        $nomes = [1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

        return collect(range(1, 12))->map(function (int $mes) use ($realizados, $previstos, &$acumuladoReal, &$acumuladoPrev, $nomes) {
            $real = $realizados->filter(fn ($l) => (int) $l->data_pagamento->format('n') === $mes);
            $prev = $previstos->filter(fn ($l) => (int) ($l->data_vencimento ?? $l->data_lancamento)->format('n') === $mes);

            $linha = [
                'mes' => $mes,
                'nome' => $nomes[$mes],
                'receita_realizada' => round((float) $real->where('tipo', 'receita')->sum('valor'), 2),
                'receita_prevista' => round((float) $prev->where('tipo', 'receita')->sum('valor'), 2),
                'despesa_realizada' => round((float) $real->where('tipo', 'despesa')->sum('valor'), 2),
                'despesa_prevista' => round((float) $prev->where('tipo', 'despesa')->sum('valor'), 2),
            ];
            $linha['saldo_realizado'] = round($linha['receita_realizada'] - $linha['despesa_realizada'], 2);
            $linha['saldo_previsto'] = round($linha['receita_prevista'] - $linha['despesa_prevista'], 2);
            $acumuladoReal = round($acumuladoReal + $linha['saldo_realizado'], 2);
            $acumuladoPrev = round($acumuladoPrev + $linha['saldo_previsto'], 2);
            $linha['acumulado_realizado'] = $acumuladoReal;
            $linha['acumulado_previsto'] = $acumuladoPrev;

            return $linha;
        });
    }

    private function ordenar(array $dados): array
    {
        ksort($dados);
        foreach ($dados as $chave => $valor) {
            if (is_array($valor)) {
                $dados[$chave] = $this->ordenar($valor);
            } elseif (is_float($valor) || is_int($valor)) {
                $dados[$chave] = number_format((float) $valor, 2, '.', '');
            }
        }

        return $dados;
    }
}
