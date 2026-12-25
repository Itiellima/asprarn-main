<?php

namespace App\Models\Video;

use App\Models\Associado;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Voto extends Model
{
    protected $table = 'transmissao_votos';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['votado_em' => 'datetime'];

    public function votacao()
    {
        return $this->belongsTo(Votacao::class, 'votacao_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function associado()
    {
        return $this->belongsTo(Associado::class)->withoutGlobalScopes();
    }
}
