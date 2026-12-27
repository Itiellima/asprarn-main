<?php

namespace App\Models\Recado;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Mensagem extends Model
{
    protected $table = 'recado_mensagens';

    protected $guarded = ['id'];

    protected $casts = ['importante' => 'boolean', 'apagada_em' => 'datetime'];

    /** Quem escreveu pode apagar para todos até este tempo depois de enviar */
    public const MINUTOS_PARA_APAGAR = 15;

    public function autor()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function conversa()
    {
        return $this->belongsTo(Conversa::class, 'conversa_id');
    }
}
