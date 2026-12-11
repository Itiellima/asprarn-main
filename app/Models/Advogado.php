<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Advogado que atende os associados. Só o nome é obrigatório. */
class Advogado extends Model
{
    protected $table = 'advogados';

    protected $fillable = ['nome', 'oab', 'telefone', 'email', 'ativo'];

    protected $casts = [
        'ativo' => 'boolean',
    ];

    public function atendimentos()
    {
        return $this->hasMany(Atendimento::class);
    }

    public function scopeAtivos(Builder $query): Builder
    {
        return $query->where('ativo', true);
    }
}
