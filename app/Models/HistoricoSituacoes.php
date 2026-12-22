<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

class HistoricoSituacoes extends Model
{
    use Auditavel;

    public function associado() {
        return $this->belongsTo(Associado::class);
    }

    protected $fillable = [
        'associado_id',
        'situacao',
        'observacao',
        'data_inicio',
        'data_fim',
    ];

    public function descricaoAuditoria(): string
    {
        $nome = \App\Models\Associado::withoutGlobalScope('regional')->whereKey($this->associado_id)->value('nome');

        return 'Histórico de situação' . ($nome ? " de {$nome}" : '');
    }
}
