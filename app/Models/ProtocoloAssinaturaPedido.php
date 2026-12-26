<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pedido para alguém assinar um documento (entra na lista "Para assinar" dessa pessoa, como o bloco de assinatura do SEI) */
class ProtocoloAssinaturaPedido extends Model
{
    protected $table = 'protocolo_assinatura_pedidos';

    protected $guarded = ['id'];

    protected $casts = ['atendido_em' => 'datetime', 'cancelado_em' => 'datetime'];

    public function documento()
    {
        return $this->belongsTo(ProtocoloDocumento::class, 'documento_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function solicitante()
    {
        return $this->belongsTo(User::class, 'solicitado_por');
    }

    public function scopePendentes($q)
    {
        return $q->whereNull('atendido_em')->whereNull('cancelado_em');
    }
}
