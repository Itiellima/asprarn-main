<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JogoPergunta extends Model
{
    protected $table = 'jogo_perguntas';

    protected $guarded = ['id'];

    protected $casts = ['opcoes' => 'array', 'ativo' => 'boolean'];
}
