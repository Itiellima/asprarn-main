<?php

namespace App\Http\Middleware;

use App\Listeners\RegistrarAcessos;
use App\Models\SessaoAcesso;
use Closure;
use Illuminate\Http\Request;

/**
 * Marca a última atividade da sessão de acesso e conta as páginas abertas.
 * É isso que permite saber quanto tempo cada pessoa ficou no sistema.
 */
class RegistrarAtividade
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        $user = $request->user();

        // A página perguntando sozinha se há chamada não é uso do sistema
        if (!$user || !$request->hasSession() || $request->routeIs('video.para-mim')) {
            return $response;
        }

        $id = $request->session()->get(RegistrarAcessos::CHAVE_SESSAO);

        // Sessão aberta antes desta versão do sistema: começa a contar a partir de agora
        if (!$id) {
            $sessao = SessaoAcesso::create([
                'user_id' => $user->id,
                'session_id' => $request->session()->getId(),
                'ip' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500) ?: null,
                'entrou_em' => now(),
                'ultima_atividade_em' => now(),
            ]);
            $request->session()->put(RegistrarAcessos::CHAVE_SESSAO, $sessao->id);
            $id = $sessao->id;
        }

        $paginaAberta = $request->isMethod('GET') && !$request->expectsJson() && !$request->hasHeader('X-Livewire');

        $query = SessaoAcesso::whereKey($id)->whereNull('saiu_em');

        if ($paginaAberta) {
            $query->update(['ultima_atividade_em' => now(), 'paginas' => \DB::raw('paginas + 1')]);
        } else {
            $query->update(['ultima_atividade_em' => now()]);
        }

        return $response;
    }
}
