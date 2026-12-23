<?php

namespace App\Models\Votacao;

use App\Models\Associado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma linha da folha de votação: quem pode votar e se já votou (nunca em quem) */
class Eleitor extends Model
{
    protected $table = 'vot_eleitores';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['votou_em' => 'datetime', 'codigo_gerado_em' => 'datetime'];

    protected $hidden = ['codigo_hash'];

    public function pleito(): BelongsTo
    {
        return $this->belongsTo(Pleito::class, 'pleito_id');
    }

    public function associado(): BelongsTo
    {
        return $this->belongsTo(Associado::class, 'associado_id')->withoutGlobalScope('regional');
    }

    public function cedula(): BelongsTo
    {
        return $this->belongsTo(Cedula::class, 'cedula_id');
    }
}
