<?php

namespace App\Models\Plantao;

use App\Models\Associado;
use App\Models\ProtocoloUnidade;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Caso extends Model
{
    protected $table = 'plantao_casos';

    protected $guarded = ['id'];

    protected $casts = ['urgente' => 'boolean', 'atendido_em' => 'datetime', 'distribuido_em' => 'datetime'];

    public const CANAIS = ['video' => 'Chamada de vídeo', 'whatsapp' => 'WhatsApp do Plantão', 'telefone' => 'Telefone', 'presencial' => 'Presencial'];

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    public function associado()
    {
        return $this->belongsTo(Associado::class)->withoutGlobalScopes();
    }

    public function atendente()
    {
        return $this->belongsTo(User::class, 'atendido_por');
    }

    public function advogado()
    {
        return $this->belongsTo(User::class, 'destino_user_id');
    }

    public function setor()
    {
        return $this->belongsTo(ProtocoloUnidade::class, 'destino_unidade_id');
    }

    public function distribuidor()
    {
        return $this->belongsTo(User::class, 'distribuido_por');
    }

    public function canalNome(): string
    {
        return self::CANAIS[$this->canal] ?? $this->canal;
    }
}
