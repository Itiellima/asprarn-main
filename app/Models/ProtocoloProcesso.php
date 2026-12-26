<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProtocoloProcesso extends Model
{
    use Auditavel;

    protected $table = 'protocolo_processos';

    protected $guarded = ['id'];

    protected $casts = [
        'aberto_pelo_associado' => 'boolean',
        'aguardando_interessado' => 'boolean',
        'prazo_interessado' => 'date',
        'concluido_em' => 'datetime',
    ];

    protected $attributes = ['status' => 'aberto', 'nivel_acesso' => 'restrito'];

    public const NIVEIS = [
        'publico' => ['Público', 'Qualquer setor pode consultar.'],
        'restrito' => ['Restrito', 'Só os setores por onde o processo passou.'],
        'sigiloso' => ['Sigiloso', 'Só as pessoas credenciadas.'],
    ];

    public const STATUS = [
        'aberto' => ['Em andamento', 'primary'],
        'sobrestado' => ['Sobrestado', 'warning'],
        'concluido' => ['Concluído', 'success'],
        'arquivado' => ['Arquivado', 'secondary'],
        'anexado' => ['Anexado', 'dark'],
    ];

    public function tipo(): BelongsTo
    {
        return $this->belongsTo(ProtocoloTipo::class);
    }

    public function interessado(): BelongsTo
    {
        return $this->belongsTo(Associado::class, 'interessado_associado_id');
    }

    public function unidadeGeradora(): BelongsTo
    {
        return $this->belongsTo(ProtocoloUnidade::class, 'unidade_geradora_id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aberto_por');
    }

    /** Setores onde o processo está aberto agora */
    public function abertoEm(): BelongsToMany
    {
        return $this->belongsToMany(ProtocoloUnidade::class, 'protocolo_processo_unidade', 'processo_id', 'unidade_id')
            ->withPivot(['id', 'enviado_por', 'enviado_em', 'recebido_por', 'recebido_em', 'prazo']);
    }

    public function tramitou(): BelongsToMany
    {
        return $this->belongsToMany(ProtocoloUnidade::class, 'protocolo_processo_tramitou', 'processo_id', 'unidade_id');
    }

    public function credenciados(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'protocolo_credenciais', 'processo_id', 'user_id')->withPivot(['concedida_por', 'concedida_em']);
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(ProtocoloDocumento::class, 'processo_id')->orderBy('ordem');
    }

    public function andamentos(): HasMany
    {
        return $this->hasMany(ProtocoloAndamento::class, 'processo_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Processo principal, quando este foi anexado a outro */
    public function anexadoA(): BelongsTo
    {
        return $this->belongsTo(self::class, 'anexado_a_id');
    }

    /** Processos anexados a este (tramitam dentro dele) */
    public function anexados(): HasMany
    {
        return $this->hasMany(self::class, 'anexado_a_id')->orderBy('id');
    }

    /** Relacionamentos ativos nos dois sentidos (só "relacionado"; a anexação usa anexado_a_id) */
    public function relacionados(): \Illuminate\Support\Collection
    {
        $rels = ProtocoloRelacionamento::ativos()->where('tipo', 'relacionado')
            ->where(fn ($q) => $q->where('processo_id', $this->id)->orWhere('relacionado_id', $this->id))
            ->with(['processo.tipo', 'relacionado.tipo', 'autor:id,name'])->latest('id')->get();

        return $rels->map(function ($r) {
            $r->outro = $r->processo_id === $this->id ? $r->relacionado : $r->processo;

            return $r;
        });
    }

    public function designacoes(): HasMany
    {
        return $this->hasMany(ProtocoloDesignacao::class, 'processo_id')->latest('id');
    }

    public function camposValores(): HasMany
    {
        return $this->hasMany(ProtocoloProcessoCampo::class, 'processo_id');
    }

    public function ciencias(): HasMany
    {
        return $this->hasMany(ProtocoloCiencia::class, 'processo_id')->latest('id');
    }

    public function publicacoes(): HasMany
    {
        return $this->hasMany(ProtocoloPublicacao::class, 'processo_id')->latest('id');
    }

    public function nomeInteressado(): ?string
    {
        return $this->interessado?->nome ?? $this->interessado_nome;
    }

    public function statusDescricao(): string
    {
        return self::STATUS[$this->status][0] ?? $this->status;
    }

    public function statusCor(): string
    {
        return self::STATUS[$this->status][1] ?? 'secondary';
    }

    public function nivelDescricao(): string
    {
        return self::NIVEIS[$this->nivel_acesso][0] ?? $this->nivel_acesso;
    }

    public function emTramitacao(): bool
    {
        return in_array($this->status, ['aberto', 'sobrestado'], true);
    }

    public function descricaoAuditoria(): string
    {
        return "Processo {$this->numero}";
    }
}
