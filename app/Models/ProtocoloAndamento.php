<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Histórico do processo: só se acrescenta, nunca se altera */
class ProtocoloAndamento extends Model
{
    protected $table = 'protocolo_andamentos';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['visivel_interessado' => 'boolean', 'created_at' => 'datetime'];

    public function unidade(): BelongsTo
    {
        return $this->belongsTo(ProtocoloUnidade::class, 'unidade_id');
    }

    public function paraUnidade(): BelongsTo
    {
        return $this->belongsTo(ProtocoloUnidade::class, 'para_unidade_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }
}
