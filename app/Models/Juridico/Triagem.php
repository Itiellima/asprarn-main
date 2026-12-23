<?php

namespace App\Models\Juridico;

use App\Models\Associado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Triagem extends Model
{
    protected $table = 'jur_triagens';

    protected $guarded = ['id'];

    protected $casts = [
        'perguntas' => 'array', 'respostas' => 'array',
        'expira_em' => 'datetime', 'aberta_em' => 'datetime', 'respondida_em' => 'datetime',
    ];

    protected $attributes = ['status' => 'pendente'];

    public function caso(): BelongsTo
    {
        return $this->belongsTo(Caso::class, 'caso_id');
    }

    public function associado(): BelongsTo
    {
        return $this->belongsTo(Associado::class)->withoutGlobalScope('regional');
    }

    public function valida(): bool
    {
        return $this->status === 'pendente' && $this->expira_em->isFuture();
    }
}
