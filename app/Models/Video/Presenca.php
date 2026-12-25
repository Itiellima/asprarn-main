<?php

namespace App\Models\Video;

use App\Models\Associado;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Presenca extends Model
{
    protected $table = 'transmissao_presencas';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['entrou_em' => 'datetime', 'visto_em' => 'datetime', 'ciente_em' => 'datetime'];

    public function transmissao()
    {
        return $this->belongsTo(Transmissao::class, 'transmissao_id');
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
