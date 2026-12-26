<?php

namespace App\Http\Controllers;

use App\Models\PushInscricao;
use App\Services\App\NotificacaoCelular;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** App no celular: ativar/desativar notificações neste aparelho e mandar um teste */
class AppCelularController extends Controller
{
    public function inscrever(Request $r, NotificacaoCelular $cel): JsonResponse
    {
        $d = $r->validate([
            'endpoint' => ['required', 'url', 'max:700', 'starts_with:https://'],
            'keys.p256dh' => ['required', 'string', 'max:120'],
            'keys.auth' => ['required', 'string', 'max:60'],
        ]);
        $cel->inscrever($r->user(), $d, $r->userAgent());

        return response()->json(['ok' => true, 'aparelhos' => PushInscricao::where('user_id', $r->user()->id)->count()]);
    }

    public function desinscrever(Request $r): JsonResponse
    {
        $endpoint = (string) $r->input('endpoint');
        PushInscricao::where('user_id', $r->user()->id)->where('endpoint_hash', hash('sha256', $endpoint))->delete();

        return response()->json(['ok' => true]);
    }

    public function testar(Request $r, NotificacaoCelular $cel): JsonResponse
    {
        $n = $cel->enviar($r->user(), 'ASPRA PM/RN', 'Pronto! As notificações da ASPRA vão chegar neste aparelho.', url('/minha-area/avisos'));

        return response()->json(['ok' => $n > 0, 'aparelhos' => $n]);
    }
}
