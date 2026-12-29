<?php

namespace App\Models\Plantao;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Escala extends Model
{
    protected $table = 'plantao_escalas';

    protected $guarded = ['id'];

    protected $casts = ['inicio' => 'datetime', 'fim' => 'datetime'];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Valendo neste momento */
    public function scopeAgora($q)
    {
        return $q->where('inicio', '<=', now())->where(fn ($f) => $f->whereNull('fim')->orWhere('fim', '>', now()));
    }
}
