<?php

namespace App\Models\Reuniao;

use Illuminate\Database\Eloquent\Model;

/** Mensagens de conexão entre os navegadores (WebRTC), entregues pela própria página da reunião */
class Sinal extends Model
{
    protected $table = 'reuniao_sinais';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];
}
