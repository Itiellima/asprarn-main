<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Filiação feita pelo site, aguardando a autorização do presidente (ou de quem ele delegou) */
class PedidoFiliacao extends Model
{
    protected $table = 'pedidos_filiacao';

    public const PENDENTE = 'pendente';
    public const AUTORIZADO = 'autorizado';
    public const RECUSADO = 'recusado';

    protected $fillable = ['nome', 'cpf', 'email', 'dados', 'foto_path', 'status', 'associado_id'];

    protected $casts = ['dados' => 'encrypted:array'];

    public function associado()
    {
        return $this->belongsTo(Associado::class);
    }

    public function aprovacao()
    {
        return $this->hasOne(Aprovacao::class, 'alvo_id')->where('alvo_tipo', 'PedidoFiliacao')->latestOfMany();
    }

    public function scopePendentes($q)
    {
        return $q->where('status', self::PENDENTE);
    }
}
