<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/** Entrada ou saída do quadro de associados (filiação, desfiliação, refiliação), com data e motivo */
class MovimentacaoAssociado extends Model
{
    use Auditavel;

    public const FILIACAO = 'filiacao';
    public const DESFILIACAO = 'desfiliacao';
    public const REFILIACAO = 'refiliacao';

    public const TIPOS = [
        self::FILIACAO => 'Filiação',
        self::DESFILIACAO => 'Desfiliação',
        self::REFILIACAO => 'Refiliação',
    ];

    /** Motivos de desfiliação oferecidos na tela (a lista pode ser ajustada aqui) */
    public const MOTIVOS_DESFILIACAO = [
        'A pedido do associado',
        'Saiu da folha de pagamento',
        'Falecimento',
        'Inadimplência',
        'Filiou-se a outra entidade',
        'Exclusão pela diretoria',
        'Outro',
    ];

    protected $table = 'movimentacoes_associados';

    protected $fillable = ['associado_id', 'tipo', 'data', 'motivo', 'observacao', 'origem', 'regional_id', 'user_id'];

    // conferir/conferido_em/conferido_por: só pela conferência da carga inicial (MovimentacaoAssociadoService)

    protected $casts = ['data' => 'date', 'conferir' => 'boolean', 'conferido_em' => 'datetime'];

    public function associado()
    {
        return $this->belongsTo(Associado::class)->withoutGlobalScope('regional');
    }

    public function regional()
    {
        return $this->belongsTo(Regional::class);
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function tipoDescricao(): string
    {
        return self::TIPOS[$this->tipo] ?? $this->tipo;
    }

    public function descricaoAuditoria(): string
    {
        $nome = Associado::withoutGlobalScope('regional')->whereKey($this->associado_id)->value('nome');

        return $this->tipoDescricao() . ($nome ? " de {$nome}" : '');
    }
}
