<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class Plano extends Model
{
    use Auditavel;

    public function associados()
    {
        return $this->belongsToMany(Associado::class, 'associado_plano')
                ->withPivot(['data_inicio', 'data_fim', 'ativo'])
                ->withTimestamps();
    }

    /** Vínculos associado x plano que valem hoje: ativos, já começados e ainda não terminados */
    public static function vinculosEmVigor(): Builder
    {
        $hoje = now()->toDateString();

        return DB::table('associado_plano')->where('associado_plano.ativo', true)
            ->where(fn ($q) => $q->whereNull('associado_plano.data_inicio')->orWhere('associado_plano.data_inicio', '<=', $hoje))
            ->where(fn ($q) => $q->whereNull('associado_plano.data_fim')->orWhere('associado_plano.data_fim', '>=', $hoje));
    }

    protected $fillable = [
        'nome',
        'descricao',
        'beneficios',
        'ativo',
        'preco',
        'historico'
    ];

    protected $casts = [
        'beneficios' => 'array',
        'preco' => 'decimal:2',
    ];

    
}
