<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Designação de uma pessoa para uma função num processo (ex.: escrivão da sindicância), com o ato que a designou */
class ProtocoloDesignacao extends Model
{
    protected $table = 'protocolo_designacoes';

    protected $guarded = ['id'];

    protected $casts = ['revogada_em' => 'datetime'];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function funcao()
    {
        return $this->belongsTo(ProtocoloFuncao::class, 'funcao_id');
    }

    public function autor()
    {
        return $this->belongsTo(User::class, 'designado_por');
    }

    public function scopeAtivas($q)
    {
        return $q->whereNull('revogada_em');
    }
}
