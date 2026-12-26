<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Model;

class VendaItem extends Model
{
    protected $table = 'loja_venda_itens';

    public $timestamps = false;

    protected $guarded = ['id'];

    public function produto()
    {
        return $this->belongsTo(Produto::class);
    }
}
