<?php

namespace App\Listeners;

use App\Models\SessaoAcesso;
use App\Services\AuditoriaService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;

/**
 * Entradas e saídas do sistema: abre/fecha a sessão de acesso e grava na auditoria.
 * (Os listeners de app/Listeners são descobertos sozinhos pelo Laravel.)
 */
class RegistrarAcessos
{
    public const CHAVE_SESSAO = 'sessao_acesso_id';

    public function __construct(private AuditoriaService $auditoria)
    {
    }

    public function handleLogin(Login $event): void
    {
        // Acesso que acompanha o cargo: ao entrar, confere os setores de quem ocupa cargo na Diretoria
        if ($event->user instanceof \App\Models\User && $event->user->associado_id) {
            try {
                app(\App\Services\Protocolo\SetoresPorCargoService::class)->sincronizar($event->user);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $request = request();
        $agora = now();

        $sessao = SessaoAcesso::create([
            'user_id' => $event->user->getAuthIdentifier(),
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500) ?: null,
            'entrou_em' => $agora,
            'ultima_atividade_em' => $agora,
        ] + $this->aparelho($request));

        // O id da sessão do Laravel muda logo depois do login; o nosso fica guardado na sessão
        if ($request->hasSession()) {
            $request->session()->put(self::CHAVE_SESSAO, $sessao->id);
        }

        $this->auditoria->registrar('login', [
            'recurso_tipo' => 'SessaoAcesso',
            'recurso_id' => $sessao->id,
            'recurso_descricao' => $event->remember ? 'Entrou (lembrar-me)' : 'Entrou',
        ], $event->user);
    }

    /** Marca do navegador e nomes dados ao aparelho e ao IP (Acessos ao sistema) */
    private function aparelho($request): array
    {
        try {
            return app(\App\Services\EquipamentoAcessoService::class)->identificar($request);
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    public function handleLogout(Logout $event): void
    {
        if (!$event->user) {
            return;
        }

        $request = request();
        $id = $request->hasSession() ? $request->session()->get(self::CHAVE_SESSAO) : null;

        if ($id) {
            SessaoAcesso::whereKey($id)->whereNull('saiu_em')->update([
                'saiu_em' => now(),
                'ultima_atividade_em' => now(),
                'motivo_saida' => 'logout',
            ]);
        }

        $this->auditoria->registrar('logout', [
            'recurso_tipo' => 'SessaoAcesso',
            'recurso_id' => $id,
        ], $event->user);
    }

    public function handleFailed(Failed $event): void
    {
        // Guarda o e-mail tentado, nunca a senha
        $email = $event->credentials['email'] ?? null;

        $this->auditoria->registrar('login_falhou', [
            'recurso_descricao' => $email ? mb_substr((string) $email, 0, 255) : null,
        ], $event->user instanceof \App\Models\User ? $event->user : null, false);
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        $this->auditoria->registrar('senha_alterada', [
            'recurso_tipo' => 'User',
            'recurso_id' => $event->user->getAuthIdentifier(),
            'recurso_descricao' => 'Redefiniu a senha pelo link de recuperação',
        ], $event->user);
    }
}
