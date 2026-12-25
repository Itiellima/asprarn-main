<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tipo de cobrança com preço padrão (mensalidade social, taxas, eventos...) — editável pelo financeiro */
class CobrancaTipo extends Model
{
    protected $table = 'cobranca_tipos';

    protected $guarded = ['id'];

    protected $casts = ['valor' => 'decimal:2', 'formas' => 'array', 'ativo' => 'boolean', 'gera_mensalidade' => 'boolean',
        'multa_percentual' => 'decimal:2', 'juros_mes_percentual' => 'decimal:2'];

    public const FORMAS = ['pix' => 'Pix', 'boleto' => 'Boleto', 'cartao' => 'Cartão de crédito', 'transferencia' => 'Transferência bancária'];

    public function categoria()
    {
        return $this->belongsTo(FinanceiroCategoria::class, 'categoria_id');
    }

    public function aceita(string $forma): bool
    {
        return in_array($forma, $this->formas ?? [], true);
    }
}
