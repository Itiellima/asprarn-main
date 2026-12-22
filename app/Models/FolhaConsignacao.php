<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma competência da folha de consignações do Governo do RN.
 * Fica "em conferência" até alguém confirmar; só então gera os pagamentos e o financeiro.
 * As regras ficam em App\Services\Consignacao\FolhaConsignacaoService.
 */
class FolhaConsignacao extends Model
{
    use Auditavel;

    public const CONFERENCIA = 'conferencia';
    public const CONFIRMADA = 'confirmada';
    public const CANCELADA = 'cancelada';

    public const STATUS = [
        self::CONFERENCIA => ['Em conferência', 'warning'],
        self::CONFIRMADA => ['Confirmada', 'success'],
        self::CANCELADA => ['Cancelada', 'secondary'],
    ];

    protected $table = 'folhas_consignacao';

    // Mesmo padrão do banco, para o objeto recém-criado já saber que está em conferência
    protected $attributes = [
        'status' => self::CONFERENCIA,
    ];

    protected $fillable = [
        'competencia', 'arquivo_nome', 'arquivo_hash', 'resumo_nome', 'qtd_descontos', 'qtd_cpfs',
        'valor_bruto', 'valor_retencao', 'valor_liquido', 'data_credito', 'conta_id', 'observacao', 'importado_por',
    ];

    protected $casts = [
        'competencia' => 'date',
        'data_credito' => 'date',
        'confirmado_em' => 'datetime',
        'valor_bruto' => 'decimal:2',
        'valor_retencao' => 'decimal:2',
        'valor_liquido' => 'decimal:2',
        'valor_repasse_atraso' => 'decimal:2',
    ];

    public function itens()
    {
        return $this->hasMany(FolhaConsignacaoItem::class, 'folha_id');
    }

    public function secretarias()
    {
        return $this->hasMany(FolhaConsignacaoSecretaria::class, 'folha_id');
    }

    public function importador()
    {
        return $this->belongsTo(User::class, 'importado_por');
    }

    public function confirmador()
    {
        return $this->belongsTo(User::class, 'confirmado_por');
    }

    public function conta()
    {
        return $this->belongsTo(FinanceiroContaBancaria::class, 'conta_id');
    }

    public function emConferencia(): bool
    {
        return $this->status === self::CONFERENCIA;
    }

    public function competenciaDescricao(): string
    {
        $meses = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

        return $meses[(int) $this->competencia->format('n')] . '/' . $this->competencia->format('Y');
    }

    public function statusDescricao(): string
    {
        return self::STATUS[$this->status][0] ?? $this->status;
    }

    public function statusCor(): string
    {
        return self::STATUS[$this->status][1] ?? 'secondary';
    }

    public function descricaoAuditoria(): string
    {
        return 'Folha de consignações ' . $this->competenciaDescricao();
    }
}
