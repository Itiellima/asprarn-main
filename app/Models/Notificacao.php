<?php

namespace App\Models;

use App\Jobs\EnviarAvisoAssociado;
use Illuminate\Database\Eloquent\Model;

/**
 * Aviso ao associado. Sempre aparece na área dele (sistema); e, se ele (ou a equipe) deixou marcado,
 * sai também por WhatsApp e/ou e-mail. Divulgações (eventos, campanhas, convênios) têm chave própria.
 */
class Notificacao extends Model
{
    protected $table = 'notificacoes';

    public const TIPOS = ['expediente' => 'Expediente / informação', 'divulgacao' => 'Divulgação'];

    protected $fillable = ['titulo', 'mensagem', 'associado_id', 'lida', 'tipo', 'link', 'enviada_por'];

    protected $casts = ['whatsapp_em' => 'datetime', 'email_em' => 'datetime'];

    /** Ligado por padrão; o envio em massa desliga e despacha com intervalo próprio */
    public static bool $enviarPorFora = true;

    protected static function booted(): void
    {
        static::created(function (Notificacao $n) {
            if (self::$enviarPorFora && $n->associado_id) {
                EnviarAvisoAssociado::dispatch($n->id);
            }
        });
    }

    public function associado()
    {
        return $this->belongsTo(Associado::class)->withoutGlobalScope('regional');
    }
}
