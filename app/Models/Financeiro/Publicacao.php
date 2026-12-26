<?php

namespace App\Models\Financeiro;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Divulgação das contas aos associados: o Tesoureiro pede, o Presidente dá o aval (ou recusa / suspende, com motivo) */
class Publicacao extends Model
{
    protected $table = 'transparencia_publicacoes';

    public const AGUARDANDO = 'aguardando_aval';
    public const PUBLICADA = 'publicada';
    public const RECUSADA = 'recusada';
    public const SUSPENSA = 'suspensa';

    public const STATUS = [
        self::AGUARDANDO => ['Aguardando o aval do Presidente', 'warning'],
        self::PUBLICADA => ['Divulgada aos associados', 'success'],
        self::RECUSADA => ['Recusada pelo Presidente', 'danger'],
        self::SUSPENSA => ['Divulgação suspensa', 'secondary'],
    ];

    protected $fillable = ['periodicidade', 'nome', 'inicio', 'fim', 'status', 'pedido_por', 'pedido_em', 'aval_por', 'aval_em', 'motivo'];

    protected $casts = ['inicio' => 'date', 'fim' => 'date', 'pedido_em' => 'datetime', 'aval_em' => 'datetime'];

    public function solicitante()
    {
        return $this->belongsTo(User::class, 'pedido_por');
    }

    public function avalista()
    {
        return $this->belongsTo(User::class, 'aval_por');
    }

    public function cobre(\Carbon\CarbonInterface $mes): bool
    {
        return $mes->copy()->startOfMonth()->betweenIncluded($this->inicio->copy()->startOfMonth(), $this->fim->copy()->startOfMonth());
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
