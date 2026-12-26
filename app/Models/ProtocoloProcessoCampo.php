<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProtocoloProcessoCampo extends Model
{
    protected $table = 'protocolo_processo_campos';

    protected $guarded = ['id'];

    public function campo()
    {
        return $this->belongsTo(ProtocoloTipoCampo::class, 'campo_id');
    }
}
