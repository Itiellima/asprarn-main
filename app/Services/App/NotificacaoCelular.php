<?php

namespace App\Services\App;

use App\Models\PushInscricao;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/** Manda a notificação para todos os aparelhos (app/navegador) em que a pessoa ativou */
class NotificacaoCelular
{
    public function inscrever(User $u, array $d, ?string $aparelho): PushInscricao
    {
        return PushInscricao::updateOrCreate(['endpoint_hash' => hash('sha256', $d['endpoint'])], [
            'user_id' => $u->id, 'endpoint' => $d['endpoint'], 'p256dh' => $d['keys']['p256dh'], 'auth' => $d['keys']['auth'],
            'aparelho' => $aparelho ? mb_substr($aparelho, 0, 120) : null, 'falhas' => 0,
        ]);
    }

    /** Devolve quantos aparelhos receberam. Com $validadeUrgente (segundos), chega na hora mesmo com o celular em repouso */
    public function enviar(User $u, string $titulo, string $texto, ?string $link = null, ?int $validadeUrgente = null): int
    {
        $push = WebPush::configurado();
        if (!$push) {
            return 0;
        }
        $ok = 0;
        foreach (PushInscricao::where('user_id', $u->id)->get() as $i) {
            try {
                $st = $push->enviar($i->endpoint, $i->p256dh, $i->auth, ['titulo' => $titulo, 'texto' => mb_substr($texto, 0, 300), 'link' => $link ?: url('/dashboard')], $validadeUrgente ?? 86400, $validadeUrgente !== null);
            } catch (\Throwable $e) {
                Log::warning("Notificação no celular não enviada ao aparelho #{$i->id}: {$e->getMessage()}");
                $st = 0;
            }
            if (in_array($st, [404, 410], true)) {
                $i->delete(); // aparelho desinstalou ou desativou: inscrição vencida
            } elseif ($st >= 200 && $st < 300) {
                $i->update(['ultimo_envio_em' => now(), 'falhas' => 0]);
                $ok++;
            } else {
                $i->increment('falhas');
                if ($i->falhas >= 10) {
                    $i->delete();
                }
            }
        }

        return $ok;
    }
}
