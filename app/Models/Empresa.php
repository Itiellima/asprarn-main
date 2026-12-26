<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

class Empresa extends Model
{
    use Auditavel;

    //

    protected $fillable = [
        'nome',
        'cnpj',
        'endereco',
        'telefone',
        'telefone_2',
        'email',
        'email_2',
        'tipo_convenio',
        'horario_trabalho',
        'data_inicio_contrato',
        'data_fim_contrato',
        'funcionarios',
        'observacoes'
    ];

    /** Serviços do convênio (consultas, exames, academia...) */
    public function servicosConvenio()
    {
        return $this->hasMany(ConvenioServico::class, 'empresa_id');
    }

    public function usuarios()
    {
        return $this->hasMany(User::class, 'empresa_id');
    }

    public function files()
    {
        return $this->morphMany(File::class, 'fileable');
    }
    
}
