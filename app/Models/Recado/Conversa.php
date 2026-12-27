<?php

namespace App\Models\Recado;

use App\Models\ProtocoloUnidade;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Conversa extends Model
{
    protected $table = 'recado_conversas';

    protected $guarded = ['id'];

    protected $casts = ['ultima_em' => 'datetime'];

    public function membros()
    {
        return $this->hasMany(Membro::class, 'conversa_id');
    }

    public function usuarios()
    {
        return $this->belongsToMany(User::class, 'recado_membros', 'conversa_id', 'user_id');
    }

    public function mensagens()
    {
        return $this->hasMany(Mensagem::class, 'conversa_id');
    }

    public function unidade()
    {
        return $this->belongsTo(ProtocoloUnidade::class, 'unidade_id');
    }

    /** Nome que aparece para quem está vendo: na conversa direta, o nome da outra pessoa */
    public function nomePara(User $u): string
    {
        if ($this->tipo === 'direta') {
            return $this->usuarios->firstWhere('id', '!=', $u->id)?->name ?? 'Conversa';
        }
        if ($this->tipo === 'setor') {
            return 'Setor: ' . ($this->unidade?->rotulo() ?? $this->nome);
        }

        return $this->nome ?? 'Grupo';
    }
}
