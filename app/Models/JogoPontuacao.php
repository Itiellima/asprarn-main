<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JogoPontuacao extends Model
{
    protected $table = 'jogo_pontuacoes';

    protected $guarded = ['id'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
