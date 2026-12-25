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

    public const USOS = ['entrada' => 'Entradas (receitas)', 'saida' => 'Saídas (despesas)', 'ambas' => 'Entradas e saídas'];

    protected $fillable = ['nome', 'codigo', 'uso', 'ativo', 'ordem'];

    protected $casts = ['ativo' => 'boolean'];

    public function lancamentos()
    {
        return $this->hasMany(FinanceiroLancamento::class, 'forma_pagamento_id');
    }

    /** Formas ativas; com o tipo do lançamento, só as de entrada (receita) ou de saída (despesa) */
    public static function ativas(?string $tipo = null)
    {
        $uso = ['receita' => 'entrada', 'despesa' => 'saida'][$tipo] ?? null;

        return static::where('ativo', true)->when($uso, fn ($q) => $q->whereIn('uso', [$uso, 'ambas']))->orderBy('ordem')->orderBy('nome')->get();
    }

    public function ehCartaoCredito(): bool
    {
        return $this->codigo === self::CARTAO_CREDITO;
    }
}
