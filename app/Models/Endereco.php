<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

class Endereco extends Model
{
    use Auditavel;

    public function associado()
    {
        return $this->belongsTo(Associado::class);
    }

    protected $fillable = [
        'cep',
        'logradouro',
        'nmr',
        'bairro',
        'cidade',
        'uf',
        'complemento',
        'associado_id'
    ];

    public function descricaoAuditoria(): string
    {
        $nome = \App\Models\Associado::withoutGlobalScope('regional')->whereKey($this->associado_id)->value('nome');

        return 'Endereço' . ($nome ? " de {$nome}" : '');
    }
}
