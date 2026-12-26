<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Anotação do setor no processo (o "post-it" do SEI): só o setor vê */
class ProtocoloAnotacao extends Model
{
    protected $table = 'protocolo_anotacoes';

    protected $guarded = ['id'];

    protected $casts = ['prioridade' => 'boolean'];

    public function autor()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
