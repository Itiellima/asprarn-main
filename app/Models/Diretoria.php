<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

class Diretoria extends Model
{
    use Auditavel;

    protected $table = 'diretorias';

    protected $fillable = [
        'nome',
        'sigla',
        'status'
    ];
}
