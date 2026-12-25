<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Serviço de uma empresa conveniada (consulta, exame, mensalidade de academia...) e quem tem direito */
class ConvenioServico extends Model
{
    protected $table = 'convenio_servicos';

    protected $guarded = ['id'];

    protected $casts = ['categorias' => 'array', 'planos' => 'array', 'dependentes' => 'boolean', 'exige_autorizacao' => 'boolean',
        'exige_em_dia' => 'boolean', 'ativo' => 'boolean', 'valor_tabela' => 'decimal:2', 'valor_associado' => 'decimal:2'];

    public function empresa()
    {
        return $this->belongsTo(Empresa::class);
    }
}
