<?php

namespace App\Models\Whatsapp;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/** Ajustes do atendimento por WhatsApp (uma linha só) */
class Configuracao extends Model
{
    use Auditavel;

    protected $table = 'wpp_config';

    protected $fillable = ['arquivos_dias'];

    protected $casts = ['arquivos_dias' => 'integer'];

    public static function atual(): self
    {
        return self::query()->orderBy('id')->first() ?? self::create(['arquivos_dias' => 90]);
    }

    public function descricaoAuditoria(): string
    {
        return 'Ajustes do atendimento por WhatsApp';
    }
}
