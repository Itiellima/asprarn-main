<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Pedido de autorização ao presidente. As regras ficam em App\Services\AprovacaoService.
 */
class Aprovacao extends Model
{
    protected $table = 'aprovacoes';

    public const PENDENTE = 'pendente';
    public const APROVADA = 'aprovada';
    public const RECUSADA = 'recusada';
    public const CANCELADA = 'cancelada';
    public const FALHOU = 'falhou';

    public const STATUS = [
        self::PENDENTE => ['Aguardando autorização', 'warning'],
        self::APROVADA => ['Autorizada', 'success'],
        self::RECUSADA => ['Recusada', 'danger'],
        self::CANCELADA => ['Cancelada', 'secondary'],
        self::FALHOU => ['Autorizada, mas não executada', 'dark'],
    ];

    public const TIPOS = [
        'usuario_perfis' => 'Alterar perfis de usuário',
        'usuario_regional' => 'Alterar regional de usuário',
        'usuario_conselho_cargo' => 'Alterar cargo no Conselho Fiscal',
        'usuario_exclusao' => 'Apagar usuário',
        'associado_exclusao' => 'Apagar associado',
        'associado_desfiliacao' => 'Desfiliar associado',
        'associado_refiliacao' => 'Refiliar associado',
        'associado_filiacao' => 'Autorizar filiação pelo site',
    ];

    protected $fillable = [
        'tipo', 'alvo_tipo', 'alvo_id', 'descricao', 'dados', 'solicitado_por', 'justificativa',
    ];

    protected $casts = [
        'dados' => 'array',
        'decidido_em' => 'datetime',
    ];

    public function solicitante()
    {
        return $this->belongsTo(User::class, 'solicitado_por');
    }

    public function decisor()
    {
        return $this->belongsTo(User::class, 'decidido_por');
    }

    public function scopePendentes(Builder $query): Builder
    {
        return $query->where('status', self::PENDENTE);
    }

    public function pendente(): bool
    {
        return $this->status === self::PENDENTE;
    }

    public function tipoDescricao(): string
    {
        return self::TIPOS[$this->tipo] ?? $this->tipo;
    }

    public function statusDescricao(): string
    {
        return self::STATUS[$this->status][0] ?? $this->status;
    }

    public function statusCor(): string
    {
        return self::STATUS[$this->status][1] ?? 'secondary';
    }
}
