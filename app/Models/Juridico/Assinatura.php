<?php

namespace App\Models\Juridico;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Assinatura extends Model
{
    protected $table = 'jur_assinaturas';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['assinado_em' => 'datetime'];

    public function documento(): BelongsTo
    {
        return $this->belongsTo(Documento::class, 'documento_id');
    }
}
