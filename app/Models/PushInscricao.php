<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PushInscricao extends Model
{
    protected $table = 'push_inscricoes';

    protected $guarded = ['id'];

    protected $casts = ['ultimo_envio_em' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
