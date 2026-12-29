<?php

namespace App\Models\Reuniao;

use App\Helpers\CpfHelper;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Participante extends Model
{
    protected $table = 'reuniao_participantes';

    protected $guarded = ['id'];

    protected $casts = [
        'externo' => 'boolean', 'cpf_previo' => 'boolean', 'aceitou_gravacao' => 'boolean',
        'ciente_em' => 'datetime', 'entrou_em' => 'datetime', 'saiu_em' => 'datetime', 'visto_em' => 'datetime',
    ];

    public const STATUS = [
        'convidado' => ['Convidado', 'secondary'], 'espera' => ['Na sala de espera', 'warning'],
        'admitido' => ['Participando', 'success'], 'recusado' => ['Entrada recusada', 'danger'], 'removido' => ['Retirado', 'dark'],
    ];

    /** Está com a página da reunião aberta agora (a página avisa a cada poucos segundos) */
    public const SEGUNDOS_VIVO = 15;

    public function reuniao()
    {
        return $this->belongsTo(Reuniao::class, 'reuniao_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function nomeExibido(): string
    {
        return $this->nome_informado ?: $this->nome;
    }

    public function cpfMascarado(): ?string
    {
        return $this->cpf ? CpfHelper::mascarar($this->cpf) : null;
    }

    public function cpfFormatado(): ?string
    {
        return $this->cpf ? CpfHelper::formatar($this->cpf) : null;
    }

    public function dentro(): bool
    {
        return $this->status === 'admitido' && $this->visto_em && $this->visto_em->gt(now()->subSeconds(self::SEGUNDOS_VIVO));
    }

    public function minutos(): int
    {
        return intdiv((int) $this->segundos, 60);
    }

    public function vinculo(): string
    {
        if ($this->externo) {
            return 'Convidado(a) de fora';
        }

        // Quem é da equipe aparece como equipe, mesmo sendo também associado(a)
        if ($this->user && $this->user->hasAnyRole(\App\Services\Plantao\PlantaoService::PERFIS_EQUIPE)) {
            return 'Equipe';
        }

        return $this->user?->associado_id ? 'Associado(a)' : 'Equipe';
    }

    /** Situação para a lista: depois de encerrada a reunião, quem entrou "participou" e quem não entrou "não entrou" */
    public function situacao(Reuniao $r): array
    {
        if ($this->dentro() && !$r->encerrada()) {
            return ['Na sala agora', 'success'];
        }
        if ($this->status === 'admitido') {
            return $r->encerrada() || $this->saiu_em ? ['Participou', 'success'] : ['Entrou (fora da sala agora)', 'secondary'];
        }
        if ($r->encerrada() && in_array($this->status, ['convidado', 'espera'], true)) {
            return ['Não entrou', 'light text-dark border'];
        }

        return self::STATUS[$this->status] ?? [$this->status, 'secondary'];
    }
}
