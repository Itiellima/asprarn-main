<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * O presidente autoriza as ações sensíveis ("senha master"), então a conta dele
 * precisa da verificação em duas etapas ativa. Sem ela, só consegue abrir o perfil
 * para ativar e sair do sistema.
 */
class ExigirDoisFatoresPresidente
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (!$user || !$user->hasRole('presidente') || $user->two_factor_confirmed_at) {
            return $next($request);
        }

        // Telas e chamadas usadas para ativar a verificação em duas etapas
        if ($request->routeIs('profile.show', 'two-factor.*', 'password.confirm*', 'logout', 'senha.trocar*')
            || $request->hasHeader('X-Livewire')
            || str_starts_with($request->path(), 'livewire/')) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'Ative a verificação em duas etapas para continuar.');
        }

        return redirect()->route('profile.show')
            ->with('error', 'Como presidente, você autoriza as ações sensíveis do sistema. Ative a verificação em duas etapas abaixo para continuar.');
    }
}
