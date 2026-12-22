<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AssinaturaDocumento extends Model
{
    use Auditavel;

    protected $table = 'assinaturas_documentos';

    protected $guarded = ['id'];

    protected $casts = [
        'seguir_ordem' => 'boolean',
        'certificado_ruk' => 'boolean',
        'enviado_em' => 'datetime',
        'concluido_em' => 'datetime',
        'ultima_consulta_em' => 'datetime',
    ];

    protected $attributes = ['status' => 'rascunho'];

    public const PROVEDORES = [
        'ruk' => 'Ruk SiGN (e-mail/WhatsApp, com ou sem certificado)',
        'govbr' => 'gov.br (cada um assina no assinador do gov.br e envia o PDF)',
    ];

    public const STATUS = [
        'rascunho' => ['Rascunho', 'secondary'],
        'enviado' => ['Aguardando assinaturas', 'warning'],
        'concluido' => ['Concluído', 'success'],
        'rejeitado' => ['Rejeitado', 'danger'],
        'bloqueado' => ['Bloqueado na RUK', 'dark'],
        'erro' => ['Erro no envio', 'danger'],
    ];

    /** Status da RUK: 0 rascunho, 1 enviado, 2 concluído, 3 bloqueado, 4 rejeitado */
    public const STATUS_RUK = [0 => 'rascunho', 1 => 'enviado', 2 => 'concluido', 3 => 'bloqueado', 4 => 'rejeitado'];

    public const VERIFICACOES = [
        '' => 'Sem verificação de identidade',
        'SELFIE' => 'Selfie',
        'IDPHOTO' => 'Foto do documento',
        'SELFIEWITHID' => 'Selfie com documento',
    ];

    public function signatarios(): HasMany
    {
        return $this->hasMany(AssinaturaSignatario::class)->orderBy('ordem')->orderBy('id');
    }

    public function criador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'criado_por');
    }

    public function origem(): MorphTo
    {
        return $this->morphTo();
    }

    public function statusDescricao(): string
    {
        return self::STATUS[$this->status][0] ?? $this->status;
    }

    public function statusCor(): string
    {
        return self::STATUS[$this->status][1] ?? 'secondary';
    }

    public function pendente(): bool
    {
        return $this->status === 'enviado';
    }

    public function concluido(): bool
    {
        return $this->status === 'concluido';
    }

    /** gov.br: o próximo a assinar (na ordem) */
    public function proximoGovbr(): ?AssinaturaSignatario
    {
        return $this->signatarios->first(fn ($s) => $s->assinado_em === null);
    }

    /** PDF mais recente: o último enviado com assinatura gov.br, ou o original */
    public function arquivoAtual(): string
    {
        return $this->arquivo_assinado
            ?? $this->signatarios->whereNotNull('arquivo_govbr')->sortByDesc('assinado_em')->first()?->arquivo_govbr
            ?? $this->arquivo_original;
    }

    public function descricaoAuditoria(): string
    {
        return "Assinatura de documento: {$this->titulo}";
    }
}
