<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Lista de eleitores congelada na abertura. Guarda SE e QUANDO o associado votou,
 * nunca EM QUEM (isso fica em eleicao_votos, sem ligação com esta tabela).
 */
class EleicaoEleitor extends Model
{
    protected $table = 'eleicao_eleitores';

    public $timestamps = false;

    protected $fillable = ['associado_id', 'nome'];

    protected $casts = [
        'votou_em' => 'datetime',
    ];

    public function eleicao()
    {
        return $this->belongsTo(Eleicao::class);
    }

    public function associado()
    {
        return $this->belongsTo(Associado::class);
    }
}
