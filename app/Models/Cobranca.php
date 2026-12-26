<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

class Cobranca extends Model
{
    use Auditavel;

    protected $table = 'cobrancas';

    protected $guarded = ['id'];

    protected $casts = ['valor' => 'decimal:2', 'valor_pago' => 'decimal:2', 'vencimento' => 'date', 'competencia' => 'date', 'pago_em' => 'date'];

    public const STATUS = ['pendente' => 'Em aberto', 'paga' => 'Paga', 'cancelada' => 'Cancelada'];

    public function associado()
    {
        return $this->belongsTo(Associado::class)->withoutGlobalScopes();
    }

    public function tipo()
    {
        return $this->belongsTo(CobrancaTipo::class, 'tipo_id');
    }

    public function vencida(): bool
    {
        return $this->status === 'pendente' && $this->vencimento->endOfDay()->isPast();
    }

    public function situacao(): string
    {
        return $this->vencida() ? 'Vencida' : (self::STATUS[$this->status] ?? $this->status);
    }

    public function cor(): string
    {
        return match (true) {
            $this->status === 'paga' => 'success',
            $this->status === 'cancelada' => 'secondary',
            $this->vencida() => 'danger',
            default => 'warning',
        };
    }

    public function descricaoAuditoria(): string
    {
        return "Cobrança {$this->numero} ({$this->descricao})";
    }

    /** Venda da loja que gerou esta cobrança (se houver) */
    public function venda()
    {
        return $this->belongsTo(\App\Models\Loja\Venda::class, 'venda_id');
    }
}
