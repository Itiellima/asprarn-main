<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CobrancaConfig extends Model
{
    protected $table = 'cobranca_config';

    protected $guarded = ['id'];

    protected $casts = ['associado_ve' => 'boolean'];

    public const PROVEDORES = [
        'manual' => ['Sem integração (Pix e transferência)', 'O associado vê a chave Pix (com QR Code e "copia e cola" no valor certo) e os dados para transferência; o financeiro dá baixa pelo extrato (importar OFX) ou à mão. Não precisa de contrato.'],
        'asaas' => ['Asaas (boleto, Pix e cartão)', 'Cria a cobrança no Asaas: o associado baixa o boleto, paga com Pix ou abre o link de cartão. A baixa é automática quando o Asaas avisa o pagamento.'],
        'n8n' => ['Outro banco (pelo n8n)', 'O sistema manda a cobrança para o n8n, que fala com o banco da ASPRA (Banco do Brasil, Sicoob, Sicredi, Inter, Itaú...) e devolve boleto, Pix ou link. O n8n também avisa os pagamentos.'],
    ];

    public static function atual(): self
    {
        return static::query()->firstOrCreate([], ['provedor' => 'manual']);
    }
}
