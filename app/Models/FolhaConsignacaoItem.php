<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Um desconto da planilha detalhada da folha (uma linha do Consig) */
class FolhaConsignacaoItem extends Model
{
    protected $table = 'folha_consignacao_itens';

    protected $guarded = ['id'];

    protected $casts = ['valor' => 'decimal:2'];

    public function folha()
    {
        return $this->belongsTo(FolhaConsignacao::class, 'folha_id');
    }

    public function associado()
    {
        return $this->belongsTo(Associado::class)->withoutGlobalScope('regional');
    }

    public function cpfMascarado(): string
    {
        $cpf = $this->cpf;

        return strlen($cpf) === 11 ? '***.' . substr($cpf, 3, 3) . '.' . substr($cpf, 6, 3) . '-**' : $cpf;
    }
}
