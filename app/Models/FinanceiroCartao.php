<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/** Cartão de crédito da ASPRA (guarda só os 4 últimos dígitos) */
class FinanceiroCartao extends Model
{
    use Auditavel;

    protected $table = 'financeiro_cartoes';

    protected $fillable = ['nome', 'bandeira', 'final', 'titular', 'dia_fechamento', 'dia_vencimento', 'limite', 'conta_pagamento_id', 'ativo'];

    protected $casts = ['limite' => 'decimal:2', 'ativo' => 'boolean'];

    public function contaPagamento()
    {
        return $this->belongsTo(FinanceiroContaBancaria::class, 'conta_pagamento_id');
    }

    public function faturas()
    {
        return $this->hasMany(FinanceiroFatura::class, 'cartao_id');
    }

    public function lancamentos()
    {
        return $this->hasMany(FinanceiroLancamento::class, 'cartao_id');
    }

    /** Quanto do limite está comprometido (parcelas ainda não pagas) */
    public function emUso(): float
    {
        return (float) $this->lancamentos()->where('situacao', 'pendente')->sum('valor');
    }

    public function descricaoAuditoria(): string
    {
        return "Cartão {$this->nome} (final {$this->final})";
    }

    public function descricao(): string
    {
        return "{$this->nome} (final {$this->final})";
    }
}
