<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProtocoloNotificacao extends Model
{
    protected $table = 'protocolo_notificacoes';

    protected $guarded = ['id'];

    protected $casts = ['entregue_ao_n8n_em' => 'datetime'];

    public function processo(): BelongsTo
    {
        return $this->belongsTo(ProtocoloProcesso::class, 'processo_id');
    }
}
