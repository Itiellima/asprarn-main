<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Assinatura (com voto e parecer, no caso dos conselheiros) de uma prestação de contas */
class PrestacaoAssinatura extends Model
{
    protected $table = 'prestacao_assinaturas';

    protected $guarded = ['id'];

    protected $casts = [
        'assinado_em' => 'datetime',
        'invalidada_em' => 'datetime',
    ];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function votoDescricao(): ?string
    {
        return $this->voto ? (PrestacaoContas::VOTOS[$this->voto] ?? $this->voto) : null;
    }

    public function papelDescricao(): string
    {
        return match ($this->papel) {
            'presidente' => 'Presidente Executivo (apresentação)',
            'tesoureiro' => 'Diretor Financeiro (apresentação)',
            'presidente_ciencia' => 'Presidente Executivo (ciência do parecer)',
            'presidente_cf' => 'Presidente do Conselho Fiscal',
            default => 'Conselheiro fiscal',
        };
    }
}
