<?php

namespace App\Models\Votacao;

use App\Models\Regional;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cedula extends Model
{
    protected $table = 'vot_cedulas';

    protected $guarded = ['id'];

    public function pleito(): BelongsTo
    {
        return $this->belongsTo(Pleito::class, 'pleito_id');
    }

    public function regional(): BelongsTo
    {
        return $this->belongsTo(Regional::class, 'regional_id');
    }

    public function opcoes(): HasMany
    {
        return $this->hasMany(Opcao::class, 'cedula_id')->orderBy('ordem')->orderBy('id');
    }
}
