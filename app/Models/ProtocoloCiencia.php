<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** "Dar ciência" de alguém da equipe em um processo ou em um documento */
class ProtocoloCiencia extends Model
{
    protected $table = 'protocolo_ciencias';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function unidade()
    {
        return $this->belongsTo(ProtocoloUnidade::class, 'unidade_id');
    }

    public function documento()
    {
        return $this->belongsTo(ProtocoloDocumento::class, 'documento_id');
    }
}
