<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Aparelho (marca do navegador) ou IP com nome dado pela Presidência, e se é da ASPRA ou pessoal */
class EquipamentoAcesso extends Model
{
    protected $table = 'equipamentos_acesso';

    protected $guarded = ['id'];

    protected $casts = ['da_aspra' => 'boolean', 'ativo' => 'boolean'];

    public function cadastradoPor()
    {
        return $this->belongsTo(User::class, 'cadastrado_por');
    }

    public function sessoes()
    {
        return $this->hasMany(SessaoAcesso::class, $this->tipo === 'ip' ? 'rede_id' : 'equipamento_id');
    }
}
