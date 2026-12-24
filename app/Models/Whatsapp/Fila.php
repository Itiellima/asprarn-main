<?php

namespace App\Models\Whatsapp;

use App\Models\Concerns\Auditavel;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Setor que atende pelo WhatsApp, com os seus atendentes */
class Fila extends Model
{
    use Auditavel;

    protected $table = 'wpp_filas';

    protected $fillable = ['nome', 'descricao', 'ativa'];

    protected $casts = ['ativa' => 'boolean'];

    public function atendentes(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'wpp_fila_user', 'fila_id', 'user_id')->orderBy('name');
    }

    public function canais(): BelongsToMany
    {
        return $this->belongsToMany(Canal::class, 'wpp_canal_fila', 'fila_id', 'canal_id')->withPivot('opcao');
    }

    public function descricaoAuditoria(): string
    {
        return "Setor de atendimento {$this->nome}";
    }
}
