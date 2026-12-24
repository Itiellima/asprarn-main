<?php

namespace App\Models\Whatsapp;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/** Um número de WhatsApp da ASPRA (ADM, Jurídico, Financeiro, Plantão Jurídico...) */
class Canal extends Model
{
    use Auditavel;

    protected $table = 'wpp_canais';

    protected $fillable = ['nome', 'numero', 'instancia', 'boas_vindas', 'fora_do_horario', 'hora_inicio', 'hora_fim', 'dias', 'padrao', 'ativo'];

    protected $casts = ['padrao' => 'boolean', 'ativo' => 'boolean'];

    /** Setores do menu deste número, na ordem das opções */
    public function filas(): BelongsToMany
    {
        return $this->belongsToMany(Fila::class, 'wpp_canal_fila', 'canal_id', 'fila_id')->withPivot('opcao')->orderByPivot('opcao');
    }

    public function noHorario(?Carbon $quando = null): bool
    {
        $quando ??= now();
        $dias = array_map('intval', array_filter(explode(',', (string) $this->dias)));
        if ($dias && !in_array($quando->dayOfWeekIso, $dias, true)) {
            return false;
        }
        if (!$this->hora_inicio || !$this->hora_fim) {
            return true;
        }
        $hora = $quando->format('H:i');

        return $hora >= substr($this->hora_inicio, 0, 5) && $hora < substr($this->hora_fim, 0, 5);
    }

    public function descricaoAuditoria(): string
    {
        return "WhatsApp {$this->nome}";
    }
}
