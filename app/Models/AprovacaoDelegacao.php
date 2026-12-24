<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Autorização que o presidente delegou a alguém, para um tipo de pedido */
class AprovacaoDelegacao extends Model
{
    protected $table = 'aprovacao_delegacoes';

    protected $fillable = ['user_id', 'tipo', 'concedida_por', 'observacao'];

    protected $casts = ['revogada_em' => 'datetime'];

    /** Tipos que podem ser delegados (o cargo no Conselho Fiscal não: é do presidente do CF) */
    public static function tiposDelegaveis(): array
    {
        return array_diff_key(Aprovacao::TIPOS, array_flip(['usuario_conselho_cargo']));
    }

    public function scopeAtivas(Builder $q): Builder
    {
        return $q->whereNull('revogada_em');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function concedente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'concedida_por');
    }
}
