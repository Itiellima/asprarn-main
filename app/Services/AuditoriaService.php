<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Grava os registros de auditoria. Um único lugar decide o que entra e o que fica de fora.
 *
 * Falha ao auditar nunca derruba a operação do usuário: vai para o log do servidor.
 */
class AuditoriaService
{
    /** Campos que nunca vão para a auditoria (segredos e carimbos automáticos) */
    public const CAMPOS_IGNORADOS = [
        'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes',
        'two_factor_confirmed_at', 'created_at', 'updated_at', 'current_team_id', 'profile_photo_path',
    ];

    /** Registra criação/alteração/exclusão de um model (chamado pelo trait Auditavel) */
    public function registrarModel(string $evento, Model $model, array $antes = [], array $depois = []): void
    {
        $antes = $this->limpar($antes);
        $depois = $this->limpar($depois);

        // Alteração que só mexeu em campos ignorados não gera registro
        if ($evento === 'alterado' && $antes === [] && $depois === []) {
            return;
        }

        $this->registrar($evento, [
            'recurso_tipo' => class_basename($model),
            'recurso_id' => $model->getKey(),
            'recurso_descricao' => $this->descricao($model),
            'antes' => $antes ?: null,
            'depois' => $depois ?: null,
        ]);
    }

    /**
     * Registra um evento qualquer (login, aprovação, exportação...).
     * $dados pode trazer recurso_tipo, recurso_id, recurso_descricao, antes, depois.
     */
    public function registrar(string $evento, array $dados = [], ?User $usuario = null, bool $usarUsuarioLogado = true): void
    {
        try {
            if ($usuario === null && $usarUsuarioLogado) {
                $usuario = Auth::user();
            }
            $request = app()->runningInConsole() && !app()->runningUnitTests() ? null : request();

            Auditoria::create(array_merge([
                'user_id' => $usuario?->id,
                'user_nome' => $usuario?->name,
                'regional_id' => $usuario?->regional_id,
                'evento' => $evento,
                'ip' => $request?->ip(),
                'user_agent' => mb_substr((string) $request?->userAgent(), 0, 500) ?: null,
                'url' => $request ? mb_substr($request->fullUrl(), 0, 500) : null,
                'metodo' => $request?->method(),
            ], $dados));
        } catch (Throwable $e) {
            Log::error('Falha ao gravar auditoria', ['evento' => $evento, 'erro' => $e->getMessage()]);
        }
    }

    private function limpar(array $valores): array
    {
        return collect($valores)
            ->except(self::CAMPOS_IGNORADOS)
            ->map(fn ($valor) => $valor instanceof \DateTimeInterface ? $valor->format('Y-m-d H:i:s') : $valor)
            ->all();
    }

    private function descricao(Model $model): ?string
    {
        if (method_exists($model, 'descricaoAuditoria')) {
            return mb_substr((string) $model->descricaoAuditoria(), 0, 255);
        }

        foreach (['nome', 'name', 'descricao', 'titulo'] as $campo) {
            if (filled($model->getAttribute($campo))) {
                return mb_substr((string) $model->getAttribute($campo), 0, 255);
            }
        }

        return null;
    }
}
