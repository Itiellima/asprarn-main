<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Registro de cada uso da IA (sem o texto enviado ou recebido) */
class IaUso extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ia_usos';

    protected $guarded = ['id'];

    protected $casts = ['sucesso' => 'boolean', 'created_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
