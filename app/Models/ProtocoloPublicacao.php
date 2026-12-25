<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Documento publicado para os associados (edital, convocação, carta, comunicado), com controle de ciência */
class ProtocoloPublicacao extends Model
{
    protected $table = 'protocolo_publicacoes';

    protected $guarded = ['id'];

    protected $casts = [
        'exige_ciencia' => 'boolean', 'no_site' => 'boolean', 'canais' => 'array',
        'publicado_em' => 'datetime', 'retirada_em' => 'datetime',
    ];

    public function documento()
    {
        return $this->belongsTo(ProtocoloDocumento::class, 'documento_id');
    }

    public function processo()
    {
        return $this->belongsTo(ProtocoloProcesso::class, 'processo_id');
    }

    public function regional()
    {
        return $this->belongsTo(Regional::class);
    }

    public function autor()
    {
        return $this->belongsTo(User::class, 'publicado_por');
    }

    public function destinatarios()
    {
        return $this->hasMany(ProtocoloPublicacaoDestinatario::class, 'publicacao_id');
    }

    public function scopeVigentes($q)
    {
        return $q->whereNull('retirada_em');
    }

    public function alcanceDescricao(): string
    {
        return $this->alcance === 'regional' ? 'Associados da ' . ($this->regional?->nome ?? 'regional') : 'Todos os associados ativos';
    }
}
