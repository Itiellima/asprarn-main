<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProtocoloPublicacaoDestinatario extends Model
{
    protected $table = 'protocolo_publicacao_destinatarios';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['visualizado_em' => 'datetime', 'ciente_em' => 'datetime', 'email_em' => 'datetime', 'whatsapp_em' => 'datetime'];

    public function publicacao()
    {
        return $this->belongsTo(ProtocoloPublicacao::class, 'publicacao_id');
    }

    public function associado()
    {
        return $this->belongsTo(Associado::class);
    }
}
