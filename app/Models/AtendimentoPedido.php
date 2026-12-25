<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pedido de atendimento feito pelo associado na Minha Página; a secretaria marca na agenda */
class AtendimentoPedido extends Model
{
    protected $table = 'atendimento_pedidos';

    protected $guarded = ['id'];

    public const AREAS = ['juridico' => 'Jurídico (advogado)', 'administrativo' => 'Secretaria / cadastro', 'financeiro' => 'Financeiro (mensalidades)',
        'social' => 'Social e convênios', 'outro' => 'Outro assunto'];

    public const STATUS = ['pendente' => 'Aguardando a ASPRA marcar', 'agendado' => 'Marcado', 'cancelado' => 'Cancelado'];

    public function associado()
    {
        return $this->belongsTo(Associado::class)->withoutGlobalScopes();
    }

    public function atendimento()
    {
        return $this->belongsTo(Atendimento::class);
    }
}
