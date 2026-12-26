<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/** Guia de autorização de um serviço conveniado para o associado ou um dependente */
class ConvenioGuia extends Model
{
    use Auditavel;

    protected $table = 'convenio_guias';

    protected $guarded = ['id'];

    protected $casts = ['validade' => 'date', 'decidido_em' => 'datetime', 'realizada_em' => 'datetime', 'valor' => 'decimal:2'];

    public const STATUS = ['pendente' => 'Aguardando a ASPRA', 'autorizada' => 'Autorizada', 'realizada' => 'Atendimento feito',
        'negada' => 'Não autorizada', 'cancelada' => 'Cancelada'];

    public function servico()
    {
        return $this->belongsTo(ConvenioServico::class, 'servico_id');
    }

    public function empresa()
    {
        return $this->belongsTo(Empresa::class);
    }

    public function associado()
    {
        return $this->belongsTo(Associado::class)->withoutGlobalScopes();
    }

    public function valida(): bool
    {
        return $this->status === 'autorizada' && (!$this->validade || $this->validade->endOfDay()->isFuture());
    }

    public function situacao(): string
    {
        return $this->status === 'autorizada' && !$this->valida() ? 'Vencida' : (self::STATUS[$this->status] ?? $this->status);
    }

    public function descricaoAuditoria(): string
    {
        return "Guia de convênio {$this->codigo}";
    }
}
