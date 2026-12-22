<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProtocoloTipo extends Model
{
    use Auditavel;

    protected $table = 'protocolo_tipos';

    protected $guarded = ['id'];

    protected $casts = ['associado_pode_abrir' => 'boolean', 'ativo' => 'boolean'];

    public function unidadeInicial(): BelongsTo
    {
        return $this->belongsTo(ProtocoloUnidade::class, 'unidade_inicial_id');
    }

    public function descricaoAuditoria(): string
    {
        return "Tipo de processo {$this->nome}";
    }
}
