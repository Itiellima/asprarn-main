<?php

namespace App\Models\Loja;

use App\Models\Associado;
use App\Models\Cobranca;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Venda extends Model
{
    protected $table = 'loja_vendas';

    protected $guarded = ['id'];

    protected $casts = ['total' => 'decimal:2', 'paga_em' => 'datetime', 'entregue_em' => 'datetime'];

    public const FORMAS = [
        'pix' => 'Pix', 'boleto' => 'Boleto', 'cartao' => 'Cartão de crédito (link de pagamento)', 'transferencia' => 'Transferência',
        'dinheiro' => 'Dinheiro (no balcão)', 'maquininha' => 'Cartão na maquininha (no balcão)',
    ];

    /** Pagas na hora, no balcão: não geram cobrança */
    public const FORMAS_BALCAO = ['dinheiro', 'maquininha'];

    public const STATUS = ['pendente' => ['Aguardando pagamento', 'warning'], 'paga' => ['Paga', 'success'], 'cancelada' => ['Cancelada', 'secondary']];

    public function itens()
    {
        return $this->hasMany(VendaItem::class, 'venda_id');
    }

    public function associado()
    {
        return $this->belongsTo(Associado::class)->withoutGlobalScopes();
    }

    public function cobranca()
    {
        return $this->belongsTo(Cobranca::class);
    }

    public function vendedor()
    {
        return $this->belongsTo(User::class, 'vendido_por');
    }

    public function comprador(): string
    {
        return $this->associado?->nome ?? $this->comprador_nome ?? '—';
    }

    public function formaDescricao(): string
    {
        return (self::FORMAS[$this->forma] ?? $this->forma) . ($this->parcelas > 1 ? " em {$this->parcelas}x" : '');
    }
}
