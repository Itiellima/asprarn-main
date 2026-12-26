<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentoAssociadoPedido extends Model
{
    protected $table = 'documentos_associado_pedidos';

    protected $guarded = ['id'];

    protected $casts = ['decidido_em' => 'datetime', 'baixado_em' => 'datetime', 'valido_ate' => 'date'];

    public const STATUS = ['pendente' => 'Aguardando autorização', 'autorizado' => 'Autorizado', 'recusado' => 'Recusado', 'cancelado' => 'Cancelado'];

    public function tipo()
    {
        return $this->belongsTo(DocumentoAssociadoTipo::class, 'tipo_id');
    }

    public function associado()
    {
        return $this->belongsTo(Associado::class)->withoutGlobalScopes();
    }

    public function decisor()
    {
        return $this->belongsTo(User::class, 'decidido_por');
    }

    public function podeBaixar(): bool
    {
        return $this->status === 'autorizado' && (!$this->valido_ate || $this->valido_ate->endOfDay()->isFuture());
    }
}
