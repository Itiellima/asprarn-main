<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Linha do resumo por secretaria: total, retenção (coluna FUNDEB) e líquido */
class FolhaConsignacaoSecretaria extends Model
{
    protected $table = 'folha_consignacao_secretarias';

    protected $guarded = ['id'];

    protected $casts = [
        'total' => 'decimal:2',
        'retencao' => 'decimal:2',
        'liquido' => 'decimal:2',
    ];
}
