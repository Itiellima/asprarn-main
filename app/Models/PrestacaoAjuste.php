<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Liberação, com motivo, para corrigir lançamentos de um mês já enviado ao Conselho Fiscal */
class PrestacaoAjuste extends Model
{
    protected $table = 'prestacao_ajustes';

    protected $guarded = ['id'];

    protected $casts = [
        'liberado_em' => 'datetime',
        'encerrado_em' => 'datetime',
        'alterou_numeros' => 'boolean',
    ];

    public function encerrador()
    {
        return $this->belongsTo(User::class, 'encerrado_por');
    }

    public function aberto(): bool
    {
        return $this->encerrado_em === null;
    }
}
