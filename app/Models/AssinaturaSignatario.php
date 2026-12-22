<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssinaturaSignatario extends Model
{
    protected $table = 'assinatura_signatarios';

    protected $guarded = ['id'];

    protected $casts = [
        'whatsapp' => 'boolean',
        'usar_certificado' => 'boolean',
        'assinado_em' => 'datetime',
    ];

    public const PAPEIS = [
        'SIGNER' => 'Signatário',
        'WITNESS' => 'Testemunha',
        'APPROVER' => 'Aprovador',
    ];

    public function documento(): BelongsTo
    {
        return $this->belongsTo(AssinaturaDocumento::class, 'assinatura_documento_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function papelDescricao(): string
    {
        return self::PAPEIS[$this->papel] ?? $this->papel;
    }
}
