<?php

namespace App\Models\Juridico;

use Illuminate\Database\Eloquent\Model;

/** Movimentação pública do processo (do CNJ/DataJud ou lançada pela equipe) */
class Movimento extends Model
{
    protected $table = 'jur_movimentos';

    protected $guarded = ['id'];

    protected $casts = ['data_hora' => 'datetime', 'decisao' => 'boolean'];

    public function caso()
    {
        return $this->belongsTo(Caso::class, 'caso_id');
    }
}
