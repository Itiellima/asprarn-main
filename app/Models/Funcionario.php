<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

class Funcionario extends Model
{
    use Auditavel;

    //
    protected $fillable = [
        'nome',
        'cpf',
        'rg',
        'pis',
        'ctps',
        'empresa',
        'funcao',
        'departamento',
        'atividade',
        'horario_trabalho',
        'email_pessoal',
        'email_profissional',
        'telefone_1',
        'telefone_2',
        'endereco',
        'data_admissao',
        'data_demissao',
        'observacoes'
    ];

    public function files()
    {
        return $this->morphMany(File::class, 'fileable');
    }
}
