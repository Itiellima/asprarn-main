<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/** Fatura mensal de um cartão: reúne as compras e parcelas que vencem naquele mês */
class FinanceiroFatura extends Model
{
    use Auditavel;

    public const ABERTA = 'aberta';
    public const PAGA = 'paga';

    protected $table = 'financeiro_faturas';

    protected $fillable = ['cartao_id', 'fechamento', 'vencimento', 'status', 'pago_em', 'conta_id'];

    protected $casts = ['fechamento' => 'date', 'vencimento' => 'date', 'pago_em' => 'date'];

    public function cartao()
    {
        return $this->belongsTo(FinanceiroCartao::class, 'cartao_id');
    }

    public function lancamentos()
    {
        return $this->hasMany(FinanceiroLancamento::class, 'fatura_id');
    }

    public function conta()
    {
        return $this->belongsTo(FinanceiroContaBancaria::class, 'conta_id');
    }

    public function total(): float
    {
        return (float) $this->lancamentos()->where('situacao', '!=', 'cancelado')->sum('valor');
    }

    /** Fechada: passou do dia de fechamento (não entra mais compra nova) */
    public function fechada(): bool
    {
        return now()->startOfDay()->gt($this->fechamento);
    }

    public function situacao(): array
    {
        return match (true) {
            $this->status === self::PAGA => ['Paga em ' . $this->pago_em?->format('d/m/Y'), 'success'],
            $this->fechada() && now()->startOfDay()->gt($this->vencimento) => ['Vencida', 'danger'],
            $this->fechada() => ['Fechada – a pagar', 'warning'],
            default => ['Aberta', 'primary'],
        };
    }

    public function descricaoAuditoria(): string
    {
        return 'Fatura ' . $this->vencimento?->format('m/Y') . ' do cartão #' . $this->cartao_id;
    }

    public function titulo(): string
    {
        $meses = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

        return 'Fatura de ' . $meses[$this->vencimento->month] . '/' . $this->vencimento->year;
    }
}
