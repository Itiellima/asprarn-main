<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Regional da ASPRA (Sede ou núcleo do interior) */
class Regional extends Model
{
    use Auditavel;

    protected $table = 'regionais';

    protected $fillable = ['nome', 'sigla', 'cidade', 'matriz', 'data_abertura', 'telefone', 'email', 'ativo'];

    protected $casts = [
        'matriz' => 'boolean',
        'ativo' => 'boolean',
        'data_abertura' => 'date',
    ];

    public function associados()
    {
        // Sem o filtro de regional: a contagem é da própria regional
        return $this->hasMany(Associado::class)->withoutGlobalScope('regional');
    }

    public function usuarios()
    {
        return $this->hasMany(User::class);
    }

    public function scopeAtivas(Builder $query): Builder
    {
        return $query->where('ativo', true);
    }

    public function descricaoAuditoria(): string
    {
        return $this->nome;
    }
}
