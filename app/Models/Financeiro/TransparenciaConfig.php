<?php

namespace App\Models\Financeiro;

use Illuminate\Database\Eloquent\Model;

/** Períodos que os associados podem escolher na Transparência (o anual, do Estatuto, fica sempre ligado) */
class TransparenciaConfig extends Model
{
    protected $table = 'transparencia_config';

    public const PERIODICIDADES = [
        'mensal' => 'Mensal', 'bimestral' => 'Bimestral', 'trimestral' => 'Trimestral', 'quadrimestral' => 'Quadrimestral',
        'semestral' => 'Semestral', 'anual' => 'Anual (Estatuto)', 'mandato' => 'Mandato',
    ];

    protected $fillable = ['periodicidades', 'alterado_por'];

    protected $casts = ['periodicidades' => 'array'];

    public static function atual(): self
    {
        return static::query()->firstOrCreate([], ['periodicidades' => array_keys(self::PERIODICIDADES)]);
    }

    /** @return array<string, string> periodicidades ligadas, na ordem da tela */
    public function ligadas(): array
    {
        $ligadas = array_unique([...($this->periodicidades ?? []), 'anual']);

        return array_filter(self::PERIODICIDADES, fn ($k) => in_array($k, $ligadas, true), ARRAY_FILTER_USE_KEY);
    }
}
