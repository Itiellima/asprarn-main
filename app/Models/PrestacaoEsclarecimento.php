<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pergunta de um conselheiro sobre a prestação de contas e a resposta da tesouraria */
class PrestacaoEsclarecimento extends Model
{
    protected $table = 'prestacao_esclarecimentos';

    protected $guarded = ['id'];

    protected $casts = ['respondido_em' => 'datetime'];

    public function autor()
    {
        return $this->belongsTo(User::class, 'perguntado_por');
    }

    public function respondente()
    {
        return $this->belongsTo(User::class, 'respondido_por');
    }
}
