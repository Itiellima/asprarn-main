<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Usuário vinculado a uma regional só enxerga os registros da própria regional.
 * Admin, presidente e quem não tem regional (equipe da Sede) enxergam tudo.
 */
class RegionalScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        // Sem login (site público, comandos, filas) não filtra
        if (!Auth::hasUser()) {
            return;
        }

        $regionalId = Auth::user()->regionalRestrita();

        if ($regionalId !== null) {
            $builder->where($model->qualifyColumn('regional_id'), $regionalId);
        }
    }
}
