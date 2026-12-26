<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Processos relacionados (consulta) ou anexados (o anexado passa a tramitar dentro do principal), como no SEI */
class ProtocoloRelacionamento extends Model
{
    protected $table = 'protocolo_relacionamentos';

    protected $guarded = ['id'];

    protected $casts = ['desfeito_em' => 'datetime'];

    public function processo()
    {
        return $this->belongsTo(ProtocoloProcesso::class, 'processo_id');
    }

    public function relacionado()
    {
        return $this->belongsTo(ProtocoloProcesso::class, 'relacionado_id');
    }

    public function autor()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeAtivos($q)
    {
        return $q->whereNull('desfeito_em');
    }
}
