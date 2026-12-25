<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** O que o contador pode ver (só leitura) */
class ContadorConfig extends Model
{
    protected $table = 'contador_config';

    protected $guarded = ['id'];

    protected $casts = ['areas' => 'array', 'mostrar_nomes' => 'boolean'];

    public const AREAS = [
        'lancamentos' => ['Contas a pagar e a receber', 'Lançamentos com categoria, vencimento, pagamento e conta'],
        'extrato' => ['Extrato e contas bancárias', 'Movimentação paga/recebida com saldo, por conta'],
        'relatorios' => ['Relatórios', 'Resultado do período e fluxo de caixa'],
        'cobrancas' => ['Cobranças aos associados', 'Totais e lista das cobranças (sem CPF; nomes só se marcado abaixo)'],
        'folhas' => ['Folha de consignações', 'Totais de cada folha do governo (sem dados dos associados)'],
        'prestacoes' => ['Prestação de contas', 'Prestações mensais e situação no Conselho Fiscal'],
        'exportar' => ['Exportar', 'Baixar Excel, CSV, OFX, PDF e o pacote do mês'],
    ];

    public static function atual(): self
    {
        return static::query()->firstOrCreate([], ['areas' => ['lancamentos', 'extrato', 'relatorios', 'exportar']]);
    }

    public function pode(string $area): bool
    {
        return in_array($area, $this->areas ?? [], true);
    }
}
