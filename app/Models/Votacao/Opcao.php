<?php

namespace App\Models\Votacao;

use App\Models\Associado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Chapa, candidato ou resposta (Sim/Não) de uma cédula */
class Opcao extends Model
{
    protected $table = 'vot_opcoes';

    protected $guarded = ['id'];

    public function cedula(): BelongsTo
    {
        return $this->belongsTo(Cedula::class, 'cedula_id');
    }

    public function associado(): BelongsTo
    {
        // Candidato de qualquer regional: sem o filtro de regional do usuário logado
        return $this->belongsTo(Associado::class, 'associado_id')->withoutGlobalScope('regional');
    }
}
