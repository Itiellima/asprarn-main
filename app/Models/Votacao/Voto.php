<?php

namespace App\Models\Votacao;

use Illuminate\Database\Eloquent\Model;

/** Voto secreto: não guarda eleitor nem hora; a chave é aleatória (uuid) */
class Voto extends Model
{
    protected $table = 'vot_votos';

    protected $guarded = [];

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;
}
