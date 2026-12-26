<?php

namespace App\Models\Juridico;

use App\Models\User;
use App\Models\Video\Transmissao;
use Illuminate\Database\Eloquent\Model;

/** Publicação do "Jurídico informa": vídeo, aviso, divulgação dos trabalhos ou orientação aos associados */
class Publicacao extends Model
{
    protected $table = 'juridico_publicacoes';

    protected $guarded = ['id'];

    protected $casts = ['aberta' => 'boolean', 'fixada' => 'boolean', 'publicada_em' => 'datetime', 'avisados_em' => 'datetime'];

    public const TIPOS = [
        'video' => ['Vídeo', 'bi-play-btn', 'danger'],
        'aviso' => ['Aviso', 'bi-megaphone', 'warning'],
        'divulgacao' => ['Trabalhos do Jurídico', 'bi-trophy', 'success'],
        'orientacao' => ['Orientação', 'bi-lightbulb', 'primary'],
    ];

    public const STATUS = [
        'rascunho' => ['Rascunho', 'secondary'],
        'aguardando' => ['Aguardando o Coordenador', 'warning'],
        'publicada' => ['Publicada', 'success'],
        'recusada' => ['Devolvida para ajuste', 'danger'],
        'arquivada' => ['Retirada do ar', 'dark'],
    ];

    public function autor()
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    public function aprovador()
    {
        return $this->belongsTo(User::class, 'aprovado_por');
    }

    public function scopePublicadas($q)
    {
        return $q->where('status', 'publicada')->orderByDesc('fixada')->orderByDesc('publicada_em');
    }

    public function tipoNome(): string
    {
        return self::TIPOS[$this->tipo][0] ?? $this->tipo;
    }

    public function embed(): ?string
    {
        return Transmissao::embed($this->link_video);
    }
}
