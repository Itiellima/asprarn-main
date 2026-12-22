<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

class DadosBancarios extends Model
{
    use Auditavel;

    public function associado() {
        return $this->belongsTo(Associado::class);
    }
    

    protected $fillable = [
        'codigo',
        'agencia',
        'banco',
        'conta',
        'operacao',
        'tipo',
        'associado_id'
    ];

    public function descricaoAuditoria(): string
    {
        $nome = \App\Models\Associado::withoutGlobalScope('regional')->whereKey($this->associado_id)->value('nome');

        return 'Dados bancários' . ($nome ? " de {$nome}" : '');
    }
}
