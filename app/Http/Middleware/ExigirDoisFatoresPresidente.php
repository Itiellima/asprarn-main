<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * O presidente autoriza as ações sensíveis ("senha master"), então a conta dele
 * precisa da verificação em duas etapas ativa. Sem ela, só consegue abrir o perfil
 * para ativar e sair do sistema.
 *
 * Vale também para os perfis do jurídico em config('juridico.perfis_2fa') (advogados), que veem casos sigilosos,
 * e para os de config('votacao.perfis_2fa') (Comissão Eleitoral), que conduzem as votações.
 */
class ExigirDoisFatoresPresidente
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        $perfisJuridico = (array) config('juridico.perfis_2fa', []);
        $perfisVotacao = (array) config('votacao.perfis_2fa', []);
        $exige = $user && ($user->autorizaSozinho()
            || ($perfisJuridico && $user->hasAnyRole($perfisJuridico))
            || ($perfisVotacao && $user->hasAnyRole($perfisVotacao))
            || $user->hasRole('contador'));

        if (!$exige || $user->two_factor_confirmed_at) {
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

        $motivo = match (true) {
            $user->autorizaSozinho() => 'Como presidente, você autoriza as ações sensíveis do sistema.',
            $user->hasRole('contador') => 'O acesso do contador mostra dados financeiros da ASPRA.',
            $perfisJuridico && $user->hasAnyRole($perfisJuridico) => 'Seu perfil no Jurídico dá acesso a dados sigilosos dos casos.',
            default => 'Seu perfil conduz as votações da ASPRA (zerésima, apuração).',
        };

        return redirect()->route('profile.show')->with('error', "{$motivo} Ative a verificação em duas etapas abaixo para continuar.");
    }
}
