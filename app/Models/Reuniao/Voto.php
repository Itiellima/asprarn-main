<?php

namespace App\Models\Reuniao;

use Illuminate\Database\Eloquent\Model;

class Voto extends Model
{
    protected $table = 'reuniao_votos';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['votado_em' => 'datetime'];

    public function votacao()
    {
        return $this->belongsTo(Votacao::class, 'votacao_id');
    }

    public function participante()
    {
        return $this->belongsTo(Participante::class, 'participante_id');
    }
}
