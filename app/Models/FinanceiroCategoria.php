<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

class FinanceiroCategoria extends Model
{
    use Auditavel;

    protected $table = 'financeiro_categorias';

    protected $fillable = [
        'codigo',
        'nome',
        'tipo',
        'grupo_id',
        'descricao',
    ];

    /** Grupo da despesa (benefício ao associado ou outro grupo nomeado) */
    public function grupo()
    {
        return $this->belongsTo(FinanceiroGrupoDespesa::class, 'grupo_id');
    }
}
