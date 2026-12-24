<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Advogado que atende os associados. Só o nome é obrigatório. */
class Advogado extends Model
{
    use Auditavel;

    protected $table = 'advogados';

    protected $fillable = ['nome', 'oab', 'telefone', 'email', 'ativo', 'user_id'];

    /** Usuário do advogado no sistema (para ser responsável pelos casos do Jurídico) */
    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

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
