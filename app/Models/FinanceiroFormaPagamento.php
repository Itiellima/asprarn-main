<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/** Forma de pagamento das contas (Pix, transferência, boleto, cartões, débito automático, dinheiro, cheque...) */
class FinanceiroFormaPagamento extends Model
{
    use Auditavel;

    public const CARTAO_CREDITO = 'cartao_credito';

    protected $table = 'financeiro_formas_pagamento';

    protected $fillable = ['nome', 'codigo', 'ativo', 'ordem'];

    protected $casts = ['ativo' => 'boolean'];

    public function lancamentos()
    {
        return $this->hasMany(FinanceiroLancamento::class, 'forma_pagamento_id');
    }

    public static function ativas()
    {
        return static::where('ativo', true)->orderBy('ordem')->orderBy('nome')->get();
    }

    public function ehCartaoCredito(): bool
    {
        return $this->codigo === self::CARTAO_CREDITO;
    }
}
