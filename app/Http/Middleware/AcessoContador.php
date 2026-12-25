<?php

namespace App\Http\Middleware;

use App\Models\ContadorConfig;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Área do contador: só leitura, só nas áreas que a ASPRA liberou e só até a data de validade do acesso.
 * Uso: ->middleware('contador:lancamentos'). A Presidência e o financeiro passam (para conferir o que o contador vê).
 */
class AcessoContador
{
    public function handle(Request $request, Closure $next, ?string $area = null)
    {
        $u = $request->user();
        if ($u && $u->hasAnyRole(['presidente', 'presidente_deliberativo', 'financeiro'])) {
            return $next($request);
        }
        if (!$u || !$u->hasRole('contador')) {
            abort(403);
        }
        if ($u->acesso_expira_em && now()->startOfDay()->gt($u->acesso_expira_em)) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->with('status', 'O seu acesso de contador venceu. Peça à ASPRA para renovar.');
        }
        if ($area && !ContadorConfig::atual()->pode($area)) {
            abort(403, 'A ASPRA não liberou esta área para o contador.');
        }

        return $next($request);
    }
}
