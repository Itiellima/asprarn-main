<?php

namespace App\Models\Juridico;

use Illuminate\Database\Eloquent\Model;

/** Histórico do caso: só se acrescenta, nunca se altera nem se apaga */
class Andamento extends Model
{
    protected $table = 'jur_andamentos';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['visivel_associado' => 'boolean', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }
}
