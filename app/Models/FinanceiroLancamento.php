<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Lançamento financeiro. Contas a pagar são despesas e contas a receber são
 * receitas; enquanto não forem pagas ficam com situação "pendente".
 * Só lançamentos "pago" entram no saldo, pela data de pagamento.
 */
class FinanceiroLancamento extends Model
{
    use Auditavel;

    public const ORIGEM_MANUAL = 'manual';
    public const ORIGEM_PAGAMENTO = 'pagamento';
    // Gerado pela confirmação da folha de consignações do governo (retenção, CPFs sem cadastro)
    public const ORIGEM_FOLHA = 'folha_consignacao';
    // Importados do extrato do banco (OFX) ou de planilha
    public const ORIGEM_OFX = 'ofx';
    public const ORIGEM_PLANILHA = 'planilha';

    protected $table = 'financeiro_lancamentos';

    protected $casts = [
        'valor' => 'decimal:2',
        'data_lancamento' => 'date',
        'data_vencimento' => 'date',
        'data_pagamento' => 'date',
    ];

    protected $attributes = [
        'situacao' => 'pendente',
        'repeticao' => 'unica',
        'origem' => self::ORIGEM_MANUAL,
    ];

    protected $fillable = [
        'tipo',
        'valor',
        'data_lancamento',
        'data_vencimento',
        'data_pagamento',
        'repeticao',
        'categoria_id',
        'categoria_nome',
        'conta_id',
        'situacao',
        'descricao',
        'observacao',
        'origem',
        'origem_id',
        'forma_pagamento_id',
        'cartao_id',
        'fatura_id',
        'compra_id',
        'parcela',
        'parcelas',
    ];

    public function categoria()
    {
        return $this->belongsTo(FinanceiroCategoria::class, 'categoria_id');
    }

    public function formaPagamento()
    {
        return $this->belongsTo(FinanceiroFormaPagamento::class, 'forma_pagamento_id');
    }

    public function cartao()
    {
        return $this->belongsTo(FinanceiroCartao::class, 'cartao_id');
    }

    public function fatura()
    {
        return $this->belongsTo(FinanceiroFatura::class, 'fatura_id');
    }

    /** Compra no cartão de crédito: paga-se pela fatura */
    public function noCartao(): bool
    {
        return $this->fatura_id !== null;
    }

    public function conta()
    {
        return $this->belongsTo(FinanceiroContaBancaria::class, 'conta_id');
    }

    public function scopePagos(Builder $query): Builder
    {
        return $query->where('situacao', 'pago');
    }

    public function scopePendentes(Builder $query): Builder
    {
        return $query->where('situacao', 'pendente');
    }

    // Pendentes primeiro, depois pagos e cancelados (funciona em MySQL e SQLite)
    public function scopeOrdenadosPorSituacao(Builder $query): Builder
    {
        return $query->orderByRaw("CASE situacao WHEN 'pendente' THEN 0 WHEN 'pago' THEN 1 ELSE 2 END");
    }

    // Gerado por um pagamento de mensalidade: deve ser editado pelo pagamento, não pelo financeiro
    public function veioDePagamento(): bool
    {
        return in_array($this->origem, [self::ORIGEM_PAGAMENTO, self::ORIGEM_FOLHA], true);
    }
}
