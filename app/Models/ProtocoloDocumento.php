<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProtocoloDocumento extends Model
{
    use Auditavel;

    protected $table = 'protocolo_documentos';

    protected $guarded = ['id'];

    protected $casts = [
        'enviado_pelo_interessado' => 'boolean',
        'visivel_interessado' => 'boolean',
        'finalizado_em' => 'datetime',
        'cancelado_em' => 'datetime',
    ];

    protected $attributes = ['status' => 'rascunho'];

    /** Espécies escritas no sistema */
    public const ESPECIES_INTERNAS = [
        'despacho' => 'Despacho',
        'oficio' => 'Ofício',
        'memorando' => 'Memorando',
        'parecer' => 'Parecer',
        'decisao' => 'Decisão',
        'certidao' => 'Certidão',
        'requerimento' => 'Requerimento',
    ];

    public const STATUS = [
        'rascunho' => ['Rascunho', 'secondary'],
        'assinado' => ['Assinado', 'success'],
        'juntado' => ['Juntado', 'info'],
        'cancelado' => ['Cancelado', 'danger'],
    ];

    public function processo(): BelongsTo
    {
        return $this->belongsTo(ProtocoloProcesso::class, 'processo_id');
    }

    public function unidade(): BelongsTo
    {
        return $this->belongsTo(ProtocoloUnidade::class, 'unidade_id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    public function assinaturas(): HasMany
    {
        return $this->hasMany(ProtocoloDocumentoAssinatura::class, 'documento_id')->orderBy('assinado_em');
    }

    public function externo(): bool
    {
        return $this->arquivo !== null;
    }

    public function rascunho(): bool
    {
        return $this->status === 'rascunho';
    }

    public function cancelado(): bool
    {
        return $this->status === 'cancelado';
    }

    public function especieDescricao(): string
    {
        return $this->externo() ? 'Documento externo' : (self::ESPECIES_INTERNAS[$this->especie] ?? ucfirst($this->especie));
    }

    public function statusDescricao(): string
    {
        return self::STATUS[$this->status][0] ?? $this->status;
    }

    public function statusCor(): string
    {
        return self::STATUS[$this->status][1] ?? 'secondary';
    }

    /** Número do documento no sistema (único, como no SEI) */
    public function numeroDocumento(): string
    {
        return str_pad((string) $this->id, 7, '0', STR_PAD_LEFT);
    }

    /** Hash do que foi assinado: texto do documento interno ou bytes do arquivo externo */
    public function hashConteudo(): string
    {
        return $this->hash ?? hash('sha256', (string) $this->conteudo);
    }

    public function descricaoAuditoria(): string
    {
        return "Documento {$this->numeroDocumento()} ({$this->titulo})";
    }
}
