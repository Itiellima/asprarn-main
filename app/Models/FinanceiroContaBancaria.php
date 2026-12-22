<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

class FinanceiroContaBancaria extends Model
{
    use Auditavel;

    protected $table = 'financeiro_contas_bancarias';
    
    protected $fillable = [
        'nome',
        'tipo',
        'banco',
        'agencia',
        'conta',
        'descricao',
    ];
}
