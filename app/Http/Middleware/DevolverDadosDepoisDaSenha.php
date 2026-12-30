<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Volta da confirmação de senha: a tela de origem abre com os campos como estavam (ver ConfirmarSenhaGuardandoDados) */
class DevolverDadosDepoisDaSenha
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->isMethod('GET') && $request->hasSession() && ($guardado = $request->session()->get(ConfirmarSenhaGuardandoDados::CHAVE))) {
            $agora = now()->unix();

            // Desistiu da confirmação: os dados vencem sozinhos. Não dá para apagar na primeira visita a outra tela,
            // porque as outras abas abertas consultam o sistema a cada poucos segundos (ex.: aviso de chamada de vídeo).
            if ($agora - $guardado['em'] > ConfirmarSenhaGuardandoDados::VALIDADE_MINUTOS * 60) {
                $request->session()->forget(ConfirmarSenhaGuardandoDados::CHAVE);
            } elseif (!$request->expectsJson()
                && $request->session()->get('auth.password_confirmed_at', 0) >= $guardado['em']
                && $this->mesmaTela($guardado['de'], $request)) {
                $request->session()->forget(ConfirmarSenhaGuardandoDados::CHAVE);
                $request->session()->now('_old_input', $guardado['input']);
                $request->session()->now('warning', 'Senha confirmada, mas a ação ainda não foi feita: confira e clique de novo no botão para concluir.'
                    . ($guardado['tinha_anexo'] ? ' Anexe o arquivo de novo.' : ''));
            }
        }

        return $next($request);
    }

    private function mesmaTela(string $de, Request $request): bool
    {
        // Request::create deixa o endereço no mesmo formato (ordem dos filtros, acentos, barra no fim)
        return Request::create(strtok($de, '#'))->fullUrl() === $request->fullUrl();
    }
}
