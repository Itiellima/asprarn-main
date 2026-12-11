<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Histórico de remarcação: de quando para quando, com qual advogado, quem fez. Só é gravado. */
class AtendimentoRemarcacao extends Model
{
    protected $table = 'atendimento_remarcacoes';

    public const UPDATED_AT = null;

    protected $fillable = [
        'data_hora_anterior', 'data_hora_nova', 'advogado_anterior_id', 'advogado_novo_id', 'user_id',
    ];

    protected $casts = [
        'data_hora_anterior' => 'datetime',
        'data_hora_nova' => 'datetime',
    ];

    public function advogadoAnterior()
    {
        return $this->belongsTo(Advogado::class, 'advogado_anterior_id');
    }

    public function advogadoNovo()
    {
        return $this->belongsTo(Advogado::class, 'advogado_novo_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
