<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

class Contato extends Model
{
    use Auditavel;

    public function associado()
    {
        return $this->belongsTo(Associado::class);
    }
    protected $fillable = [
        'tel_celular',
        'tel_residencial',
        'tel_trabalho',
        'email',
        'associado_id'
    ];

    public function descricaoAuditoria(): string
    {
        $nome = \App\Models\Associado::withoutGlobalScope('regional')->whereKey($this->associado_id)->value('nome');

        return 'Contato' . ($nome ? " de {$nome}" : '');
    }
}
