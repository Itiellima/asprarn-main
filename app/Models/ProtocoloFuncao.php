<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Função de alguém num processo (presidente da comissão, relator, escrivão...), cadastrável em Protocolo → Configurar */
class ProtocoloFuncao extends Model
{
    protected $table = 'protocolo_funcoes';

    protected $fillable = ['nome', 'pode_tramitar', 'ativo', 'ordem'];

    protected $casts = ['pode_tramitar' => 'boolean', 'ativo' => 'boolean'];
}
