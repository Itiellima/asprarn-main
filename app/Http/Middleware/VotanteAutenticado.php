<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Quem pode abrir as telas do eleitor (Votação ASPRA):
 * - o associado logado no sistema (área do associado), com a senha de sempre; ou
 * - quem entrou com CPF + código de acesso entregue pela Comissão Eleitoral (sem conta no sistema).
 *   Essa sessão expira após 15 minutos sem uso, como no sistema de 2018.
 */
class VotanteAutenticado
{
    public const MINUTOS = 15;

    public function handle(Request $request, Closure $next)
    {
        if ($request->user()?->associado_id) {
            return $next($request);
        }

        $v = $request->session()->get('votante');
        if (!$v) {
            return redirect()->route('votacao.entrar');
        }
        if (now()->timestamp - ($v['ultimo'] ?? 0) > self::MINUTOS * 60) {
            $request->session()->forget('votante');

            return redirect()->route('votacao.entrar')->with('error', 'Sua sessão expirou. Entre de novo.');
        }
        $v['ultimo'] = now()->timestamp;
        $request->session()->put('votante', $v);

        return $next($request);
    }
}
