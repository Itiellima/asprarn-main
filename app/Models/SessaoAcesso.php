<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Uma entrada no sistema: quando entrou, a última atividade, quando saiu e quantas páginas abriu.
 * Sessão sem saída e parada há mais tempo que o limite da sessão conta como "expirou".
 */
class SessaoAcesso extends Model
{
    protected $table = 'sessoes_acesso';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'entrou_em' => 'datetime',
        'ultima_atividade_em' => 'datetime',
        'saiu_em' => 'datetime',
    ];

    public function equipamento()
    {
        return $this->belongsTo(EquipamentoAcesso::class, 'equipamento_id');
    }

    public function rede()
    {
        return $this->belongsTo(EquipamentoAcesso::class, 'rede_id');
    }

    /** Celular/tablet ou computador, pelo navegador */
    public function ehCelular(): bool
    {
        return (bool) preg_match('/Android|iPhone|iPad|Mobile/i', (string) $this->user_agent);
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Ainda ativa: sem saída e com atividade dentro do tempo de sessão */
    public function ativa(): bool
    {
        return $this->saiu_em === null
            && $this->ultima_atividade_em->greaterThan(now()->subMinutes((int) config('session.lifetime', 120)));
    }

    /** Fim da sessão: a saída, ou a última atividade se expirou */
    public function fim()
    {
        return $this->saiu_em ?? $this->ultima_atividade_em;
    }

    public function duracaoMinutos(): int
    {
        return (int) $this->entrou_em->diffInMinutes($this->ativa() ? now() : $this->fim());
    }

    /** "1h 25min", "12min", "menos de 1min" */
    public function duracaoDescricao(): string
    {
        $minutos = $this->duracaoMinutos();

        if ($minutos < 1) {
            return 'menos de 1min';
        }

        $horas = intdiv($minutos, 60);
        $resto = $minutos % 60;

        return $horas > 0 ? "{$horas}h " . str_pad((string) $resto, 2, '0', STR_PAD_LEFT) . 'min' : "{$resto}min";
    }

    public function situacaoDescricao(): string
    {
        if ($this->ativa()) {
            return 'Conectado';
        }

        return $this->motivo_saida === 'logout' ? 'Saiu' : 'Sessão expirou';
    }

    /** Navegador e sistema, de forma simples ("Chrome · Windows") */
    public function aparelho(): string
    {
        $ua = (string) $this->user_agent;

        $navegador = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') => 'Opera',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Navegador',
        };

        $sistema = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iPhone/iPad',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'Mac',
            str_contains($ua, 'Linux') => 'Linux',
            default => '—',
        };

        return "{$navegador} · {$sistema}";
    }
}
