<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/** Grupo de despesas (ex.: "Benefícios aos associados", "Administração da sede"), nomeado pela tesouraria */
class FinanceiroGrupoDespesa extends Model
{
    use Auditavel;

    protected $table = 'financeiro_grupos_despesa';

    protected $fillable = ['nome', 'beneficio_associado', 'descricao', 'ordem', 'ativo'];

    protected $casts = ['beneficio_associado' => 'boolean', 'ativo' => 'boolean'];

    public function categorias()
    {
        return $this->hasMany(FinanceiroCategoria::class, 'grupo_id');
    }
}
