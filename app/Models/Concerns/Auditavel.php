<?php

namespace App\Models\Concerns;

use App\Services\AuditoriaService;

/**
 * Coloque "use Auditavel;" num model para registrar na auditoria cada criação,
 * alteração (só os campos que mudaram, com antes e depois) e exclusão.
 */
trait Auditavel
{
    public static function bootAuditavel(): void
    {
        static::created(function ($model) {
            app(AuditoriaService::class)->registrarModel('criado', $model, [], $model->getAttributes());
        });

        static::updated(function ($model) {
            $mudancas = $model->getChanges();
            $antes = array_intersect_key($model->getOriginal(), $mudancas);

            app(AuditoriaService::class)->registrarModel('alterado', $model, $antes, $mudancas);
        });

        static::deleted(function ($model) {
            app(AuditoriaService::class)->registrarModel('excluido', $model, $model->getOriginal(), []);
        });
    }
}
