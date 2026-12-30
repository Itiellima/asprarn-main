<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Arr;

/**
 * Confirmação de senha (áreas protegidas) sem perder o que foi digitado.
 * Antes: num envio de formulário (ex.: "Novo usuário da equipe"), o sistema pedia a senha e, depois de confirmar,
 * voltava sem criar nada e com os campos vazios. Agora guarda os dados, volta para a mesma tela com o formulário
 * preenchido e avisa para clicar de novo (a senha fica confirmada por 3 horas).
 */
class ConfirmarSenhaGuardandoDados extends RequirePassword
{
    public const CHAVE = 'dados_antes_da_senha';

    /** Por quanto tempo os dados esperam a confirmação da senha */
    public const VALIDADE_MINUTOS = 15;

    public function handle($request, Closure $next, $redirectToRoute = null, $passwordTimeoutSeconds = null)
    {
        if (!$request->isMethod('GET') && !$request->expectsJson() && $this->shouldConfirmPassword($request, $passwordTimeoutSeconds)) {
            $de = url()->previous();
            $request->session()->put(self::CHAVE, [
                'de' => $de,
                'em' => now()->unix(),
                // input() não traz os arquivos: eles não podem ser guardados na sessão
                'input' => Arr::except($request->input(), ['_token', '_method', 'senha', 'password', 'password_confirmation', 'current_password']),
                'tinha_anexo' => $request->allFiles() !== [],
            ]);
            $request->session()->put('url.intended', $de);

            return redirect()->route($redirectToRoute ?: 'password.confirm');
        }

        return parent::handle($request, $next, $redirectToRoute, $passwordTimeoutSeconds);
    }
}
