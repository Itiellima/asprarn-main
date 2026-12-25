<?php

namespace App\Services\Financeiro;

use App\Models\FinanceiroCartao;
use App\Models\FinanceiroCategoria;
use App\Models\FinanceiroFatura;
use App\Models\FinanceiroFormaPagamento;
use App\Models\FinanceiroLancamento;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cartão de crédito com fatura:
 *  - compra feita até o dia do fechamento entra na fatura daquele ciclo; depois dele, na do ciclo seguinte;
 *  - compra parcelada: uma despesa por parcela, cada uma na fatura do mês seguinte à anterior;
 *  - pagar a fatura dá baixa em todas as despesas dela, na data do pagamento e na conta que pagou.
 * As despesas mantêm a categoria da compra (o resultado mostra em que se gastou, não "cartão").
 */
class CartaoService
{
    public function __construct(private LancamentoService $lancamentos)
    {
    }

    /** Fatura (vencimento) em que cai uma compra feita nesta data */
    public function faturaDaCompra(FinanceiroCartao $cartao, Carbon $data, int $mesesDepois = 0): FinanceiroFatura
    {
        $fechamento = $this->diaNoMes($data->copy()->startOfMonth(), $cartao->dia_fechamento);
        if ($data->copy()->startOfDay()->gt($fechamento)) {
            $fechamento = $this->diaNoMes($data->copy()->startOfMonth()->addMonthNoOverflow(), $cartao->dia_fechamento);
        }
        $fechamento = $this->diaNoMes($fechamento->copy()->startOfMonth()->addMonthsNoOverflow($mesesDepois), $cartao->dia_fechamento);
        // Vencimento depois do fechamento: no mesmo mês se o dia for maior, senão no mês seguinte
        $vencimento = $cartao->dia_vencimento > $cartao->dia_fechamento
            ? $this->diaNoMes($fechamento->copy()->startOfMonth(), $cartao->dia_vencimento)
            : $this->diaNoMes($fechamento->copy()->startOfMonth()->addMonthNoOverflow(), $cartao->dia_vencimento);

        return FinanceiroFatura::where('cartao_id', $cartao->id)->whereDate('vencimento', $vencimento->toDateString())->first()
            ?? FinanceiroFatura::create(['cartao_id' => $cartao->id, 'vencimento' => $vencimento->toDateString(),
                'fechamento' => $fechamento->toDateString(), 'status' => FinanceiroFatura::ABERTA]);
    }

    /**
     * Lança uma compra no cartão (à vista ou parcelada).
     * @return Collection<int, FinanceiroLancamento> as parcelas
     */
    public function registrarCompra(FinanceiroCartao $cartao, array $dados): Collection
    {
        if (!$cartao->ativo) {
            throw new DomainException('Este cartão está desativado.');
        }
        $parcelas = max(1, min(48, (int) ($dados['parcelas'] ?? 1)));
        $total = round((float) $dados['valor'], 2);
        $data = Carbon::parse($dados['data_lancamento'])->startOfDay();
        $base = floor($total / $parcelas * 100) / 100;
        $compra = (string) Str::uuid();
        $forma = FinanceiroFormaPagamento::where('codigo', FinanceiroFormaPagamento::CARTAO_CREDITO)->value('id');
        $categoria = !empty($dados['categoria_id']) ? FinanceiroCategoria::find($dados['categoria_id']) : null;

        return DB::transaction(function () use ($cartao, $dados, $parcelas, $total, $data, $base, $compra, $forma, $categoria) {
            $itens = collect();
            for ($i = 1; $i <= $parcelas; $i++) {
                $fatura = $this->faturaDaCompra($cartao, $data, $i - 1);
                if ($fatura->status === FinanceiroFatura::PAGA) {
                    throw new DomainException("A {$fatura->titulo()} deste cartão já foi paga. Lance a compra numa data que caia na próxima fatura.");
                }
                $valor = $i === $parcelas ? round($total - $base * ($parcelas - 1), 2) : $base;
                $descricao = trim(($dados['descricao'] ?? '') ?: 'Compra no cartão');
                $itens->push(FinanceiroLancamento::create([
                    'tipo' => 'despesa', 'valor' => $valor, 'data_lancamento' => $data->toDateString(),
                    'data_vencimento' => $fatura->vencimento->toDateString(), 'situacao' => 'pendente', 'repeticao' => 'unica',
                    'categoria_id' => $categoria?->id, 'categoria_nome' => $categoria?->nome,
                    'descricao' => $parcelas > 1 ? "{$descricao} ({$i}/{$parcelas})" : $descricao,
                    'observacao' => $dados['observacao'] ?? null, 'origem' => FinanceiroLancamento::ORIGEM_MANUAL,
                    'forma_pagamento_id' => $forma, 'cartao_id' => $cartao->id, 'fatura_id' => $fatura->id,
                    'compra_id' => $compra, 'parcela' => $i, 'parcelas' => $parcelas,
                ]));
            }

            return $itens;
        });
    }

    /** Paga a fatura: baixa em todas as despesas dela, na data e na conta informadas */
    public function pagarFatura(FinanceiroFatura $fatura, string $data, ?int $contaId): void
    {
        if ($fatura->status === FinanceiroFatura::PAGA) {
            throw new DomainException('Esta fatura já está paga.');
        }
        $itens = $fatura->lancamentos()->where('situacao', 'pendente')->get();
        if ($itens->isEmpty()) {
            throw new DomainException('Esta fatura não tem despesas a pagar.');
        }
        $this->lancamentos->exigirMesAberto($data);

        DB::transaction(function () use ($fatura, $itens, $data, $contaId) {
            foreach ($itens as $l) {
                $l->update(['situacao' => 'pago', 'data_pagamento' => Carbon::parse($data)->toDateString(), 'conta_id' => $contaId ?? $l->conta_id]);
            }
            $fatura->update(['status' => FinanceiroFatura::PAGA, 'pago_em' => $data, 'conta_id' => $contaId]);
        });
    }

    /** Desfaz o pagamento da fatura (as despesas voltam a pendentes) */
    public function reabrirFatura(FinanceiroFatura $fatura): void
    {
        if ($fatura->status !== FinanceiroFatura::PAGA) {
            return;
        }
        $this->lancamentos->exigirMesAberto($fatura->pago_em);
        DB::transaction(function () use ($fatura) {
            $fatura->lancamentos()->where('situacao', 'pago')->update(['situacao' => 'pendente', 'data_pagamento' => null]);
            $fatura->update(['status' => FinanceiroFatura::ABERTA, 'pago_em' => null, 'conta_id' => null]);
        });
    }

    /** Exclui a compra inteira (todas as parcelas), se nenhuma foi paga */
    public function excluirCompra(FinanceiroLancamento $parcela): int
    {
        $itens = FinanceiroLancamento::where('compra_id', $parcela->compra_id)->get();
        if ($itens->contains(fn ($l) => $l->situacao === 'pago')) {
            throw new DomainException('Há parcela desta compra em fatura já paga. Lance um estorno (receita) em vez de excluir.');
        }

        return FinanceiroLancamento::where('compra_id', $parcela->compra_id)->delete();
    }

    private function diaNoMes(Carbon $mes, int $dia): Carbon
    {
        return $mes->copy()->day(min($dia, $mes->daysInMonth))->startOfDay();
    }
}
