<?php

namespace App\Models\Video;

use App\Models\Associado;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Sala extends Model
{
    use \App\Models\Concerns\TemGravacoes;

    protected $table = 'video_salas';

    protected $guarded = ['id'];

    protected $casts = ['entrou_espera_em' => 'datetime', 'visto_associado_em' => 'datetime', 'visto_atendente_em' => 'datetime', 'iniciada_em' => 'datetime',
        'encerrada_em' => 'datetime', 'consentimento_em' => 'datetime'];

    public const AREAS = ['juridico' => 'Jurídico', 'administrativo' => 'Administrativo (dúvidas)', 'convenios' => 'Convênios', 'plantao' => 'Plantão (urgências fora do expediente)'];

    public function getRouteKeyName(): string
    {
        return 'codigo';
    }

    public function associado()
    {
        return $this->belongsTo(Associado::class)->withoutGlobalScopes();
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function atendente()
    {
        return $this->belongsTo(User::class, 'atendente_id');
    }

    public function sinais()
    {
        return $this->hasMany(Sinal::class, 'sala_id');
    }

    public function aberta(): bool
    {
        return in_array($this->status, ['espera', 'chamando', 'em_andamento'], true);
    }

    /** Quando a página deste lado deu sinal pela última vez, contando do começo da chamada */
    public function ultimoSinal(string $lado): \Illuminate\Support\Carbon
    {
        $inicio = $this->iniciada_em ?? $this->created_at;

        return max($this->{"visto_{$lado}_em"} ?? $inicio, $inicio);
    }

    public function descricaoAuditoria(): string
    {
        return "Videoatendimento {$this->codigo} (" . (self::AREAS[$this->area] ?? $this->area) . ')';
    }

    public function duracao(): ?string
    {
        if (!$this->iniciada_em) {
            return null;
        }
        $s = $this->iniciada_em->diffInSeconds($this->encerrada_em ?? now());

        return sprintf('%02d:%02d', intdiv((int) $s, 60), (int) $s % 60);
    }
}
