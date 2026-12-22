<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProtocoloDocumentoAssinatura extends Model
{
    protected $table = 'protocolo_documento_assinaturas';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['assinado_em' => 'datetime'];

    public function documento(): BelongsTo
    {
        return $this->belongsTo(ProtocoloDocumento::class, 'documento_id');
    }
}
