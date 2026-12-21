<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

class FinanceiroCategoria extends Model
{
    use Auditavel;

    protected $table = 'financeiro_categorias';

    protected $fillable = [
        'nome',
        'tipo',
        'descricao',
    ];
}
