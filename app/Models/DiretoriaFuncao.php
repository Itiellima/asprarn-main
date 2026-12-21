<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

class DiretoriaFuncao extends Model
{
    use Auditavel;

    protected $table = 'diretoria_funcoes';

    protected $fillable = [
        'nome',
        'descricao',
        'status',
    ];


}
