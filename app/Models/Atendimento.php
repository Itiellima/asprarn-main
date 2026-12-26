<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Atendimento de um associado (ou de um dependente dele) com advogado. Duração fixa de 30 min.
 * As regras (conflito, remarcar, fechar) ficam em App\Services\AtendimentoService.
 *
 * O resumo é informação jurídica: só admin e moderador veem. O associado vê o assunto.
 */
class Atendimento extends Model
{
    use Auditavel;

    public const DURACAO_MINUTOS = 30;

    public const ABERTO = 'aberto';
    public const CONCLUIDO = 'concluido';
    public const FALTOU = 'faltou';
    public const CANCELADO = 'cancelado';

    public const STATUS = [
        self::ABERTO => 'Aberto',
        self::CONCLUIDO => 'Concluído',
        self::FALTOU => 'Faltou',
        self::CANCELADO => 'Cancelado',
    ];

    public const PRESENCIAL = 'presencial';
    public const ONLINE = 'online';

    public const MODALIDADES = [
        self::PRESENCIAL => 'Presencial',
        self::ONLINE => 'Online',
    ];

    protected $table = 'atendimentos';

    protected $fillable = [
        'associado_id', 'dependente_nome', 'dependente_parentesco', 'advogado_id',
        'data_hora', 'modalidade', 'local', 'link', 'assunto',
    ];

    // O resumo nunca vai junto quando o model vira array/JSON
    protected $hidden = ['resumo'];

    protected $casts = [
        'data_hora' => 'datetime',
        'fechado_em' => 'datetime',
    ];

    public function associado()
    {
        return $this->belongsTo(Associado::class);
    }

    /** Caso do Jurídico aberto a partir deste atendimento (ou ao qual ele foi ligado) */
    public function caso()
    {
        return $this->belongsTo(\App\Models\Juridico\Caso::class, 'caso_id');
    }

    public function advogado()
    {
        return $this->belongsTo(Advogado::class);
    }

    public function remarcacoes()
    {
        return $this->hasMany(AtendimentoRemarcacao::class)->latest('created_at')->latest('id');
    }

    public function criador()
    {
        return $this->belongsTo(User::class, 'criado_por');
    }

    public function fechador()
    {
        return $this->belongsTo(User::class, 'fechado_por');
    }

    public function scopeAbertos(Builder $query): Builder
    {
        return $query->where('status', self::ABERTO);
    }

    public function aberto(): bool
    {
        return $this->status === self::ABERTO;
    }

    /** Aberto e com o horário já passado: falta marcar concluído ou faltou */
    public function atrasado(): bool
    {
        return $this->aberto() && $this->data_hora->isPast();
    }

    /** Concluído/faltou só a partir do horário marcado */
    public function podeFechar(): bool
    {
        return $this->aberto() && !$this->data_hora->isFuture();
    }

    public function paraDependente(): bool
    {
        return filled($this->dependente_nome);
    }

    /** "Fulano de Tal" ou "Maria (filha) — dependente de Fulano de Tal" */
    public function atendidoDescricao(): string
    {
        if (!$this->paraDependente()) {
            return $this->associado?->nome ?? '—';
        }

        $parentesco = $this->dependente_parentesco ? " ({$this->dependente_parentesco})" : '';

        return "{$this->dependente_nome}{$parentesco} — dependente de " . ($this->associado?->nome ?? '—');
    }

    public function statusDescricao(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }

    public function statusCor(): string
    {
        return match ($this->status) {
            self::CONCLUIDO => 'success',
            self::FALTOU => 'warning',
            self::CANCELADO => 'secondary',
            default => $this->atrasado() ? 'danger' : 'primary',
        };
    }

    public function modalidadeDescricao(): string
    {
        return self::MODALIDADES[$this->modalidade] ?? $this->modalidade;
    }
}
