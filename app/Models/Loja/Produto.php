<?php

namespace App\Models\Loja;

use Illuminate\Database\Eloquent\Model;

class Produto extends Model
{
    protected $table = 'loja_produtos';

    protected $guarded = ['id'];

    /** Bucket privado do SeaweedFS: a foto é entregue pela rota "midia", como banners e posts */
    public const DISCO_FOTO = 'midia';

    protected $casts = ['preco' => 'decimal:2', 'preco_publico' => 'decimal:2', 'parcela_minima' => 'decimal:2', 'na_loja' => 'boolean', 'sob_encomenda' => 'boolean', 'ativo' => 'boolean'];

    public function disponivel(int $quantidade = 1): bool
    {
        return $this->ativo && ($this->sob_encomenda || $this->estoque === null || $this->estoque >= $quantidade);
    }

    public function precoPara(bool $associado): float
    {
        return (float) (!$associado && $this->preco_publico !== null ? $this->preco_publico : $this->preco);
    }

    /** Quantas parcelas cabem neste valor (respeita o máximo do produto e a parcela mínima) */
    public function parcelasPara(float $valor): int
    {
        $max = max(1, (int) $this->parcelas_max);
        if ((float) $this->parcela_minima > 0) {
            $max = min($max, max(1, (int) floor($valor / (float) $this->parcela_minima)));
        }

        return $max;
    }

    public function fotoUrl(): ?string
    {
        return $this->foto ? route('midia', ['path' => $this->foto]) : null;
    }
}
