<?php

namespace App\Models\Votacao;

use App\Models\Concerns\Auditavel;
use App\Models\Diretoria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Uma votação: eleição, eleição das regionais, deliberação de diretoria/conselho ou consulta aos associados */
class Pleito extends Model
{
    use Auditavel;

    protected $table = 'vot_pleitos';

    protected $guarded = ['id'];

    protected $casts = [
        'inicio' => 'datetime', 'fim' => 'datetime', 'voto_aberto' => 'boolean', 'permite_branco' => 'boolean', 'permite_nulo' => 'boolean',
        'exige_quite' => 'boolean', 'quite_referencia' => 'date', 'quite_meses' => 'integer', 'comissao' => 'array', 'resultado' => 'array',
        'zeresima_em' => 'datetime', 'encerrado_em' => 'datetime', 'apurado_em' => 'datetime', 'cancelado_em' => 'datetime',
    ];

    public const TIPOS = [
        'eleicao' => 'Eleição (Diretoria Executiva e Conselho Fiscal)',
        'regional' => 'Eleição das Regionais',
        'deliberacao' => 'Deliberação de diretoria ou conselho',
        'consulta' => 'Consulta aos associados',
    ];

    public const SITUACOES = [
        'preparacao' => ['Em preparação', 'secondary'],
        'aguardando' => ['Zerésima emitida – aguardando abertura', 'info'],
        'aberta' => ['Votação aberta', 'success'],
        'encerrada' => ['Encerrada – aguardando apuração', 'warning'],
        'apurada' => ['Apurada', 'primary'],
        'cancelada' => ['Cancelada', 'danger'],
    ];

    public function cedulas(): HasMany
    {
        return $this->hasMany(Cedula::class, 'pleito_id')->orderBy('ordem')->orderBy('id');
    }

    public function eleitores(): HasMany
    {
        return $this->hasMany(Eleitor::class, 'pleito_id');
    }

    public function votos(): HasMany
    {
        return $this->hasMany(Voto::class, 'pleito_id');
    }

    public function diretoria(): BelongsTo
    {
        return $this->belongsTo(Diretoria::class, 'diretoria_id');
    }

    public function situacao(): string
    {
        return match (true) {
            (bool) $this->cancelado_em => 'cancelada',
            (bool) $this->apurado_em => 'apurada',
            (bool) $this->encerrado_em || ($this->zeresima_em && now()->gte($this->fim)) => 'encerrada',
            $this->zeresima_em && now()->gte($this->inicio) => 'aberta',
            (bool) $this->zeresima_em => 'aguardando',
            default => 'preparacao',
        };
    }

    public function situacaoDescricao(): string
    {
        return self::SITUACOES[$this->situacao()][0];
    }

    public function situacaoCor(): string
    {
        return self::SITUACOES[$this->situacao()][1];
    }

    public function tipoDescricao(): string
    {
        return self::TIPOS[$this->tipo] ?? $this->tipo;
    }

    /** Deliberação e consulta: Sim / Não / Abstenção, em vez de chapas */
    public function porPergunta(): bool
    {
        return in_array($this->tipo, ['deliberacao', 'consulta'], true);
    }

    public function editavel(): bool
    {
        return !$this->zeresima_em && !$this->cancelado_em;
    }

    /** Meses que precisam estar pagos para o associado ser quite (do mais antigo ao mais recente, 'Y-m-01') */
    public function mesesQuite(): array
    {
        if (!$this->exige_quite || !$this->quite_referencia) {
            return [];
        }
        $ref = $this->quite_referencia->copy()->startOfMonth();

        return collect(range(max(1, $this->quite_meses) - 1, 0))->map(fn ($i) => $ref->copy()->subMonthsNoOverflow($i)->toDateString())->all();
    }

    public function descricaoAuditoria(): string
    {
        return "Votação {$this->titulo}";
    }
}
