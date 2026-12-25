<?php

namespace App\Http\Controllers\Associado;

use App\Http\Controllers\Controller;
use App\Models\Cobranca;
use App\Models\CobrancaConfig;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;

/** Minha Página → Minhas cobranças: o associado paga com boleto, Pix, cartão ou transferência */
class MinhasCobrancasController extends Controller
{
    private function associadoId(Request $request): int
    {
        abort_unless($request->user()->associado_id && CobrancaConfig::atual()->associado_ve, 403);

        return (int) $request->user()->associado_id;
    }

    public function index(Request $request)
    {
        $id = $this->associadoId($request);

        return view('cobrancas-associado.index', [
            'abertas' => Cobranca::with('tipo')->where('associado_id', $id)->where('status', 'pendente')->orderBy('vencimento')->get(),
            'pagas' => Cobranca::with('tipo')->where('associado_id', $id)->where('status', 'paga')->latest('pago_em')->limit(24)->get(),
        ]);
    }

    public function show(Request $request, Cobranca $cobranca)
    {
        abort_unless((int) $cobranca->associado_id === $this->associadoId($request), 403);
        $qr = null;
        if ($cobranca->pix_copia_cola && !$cobranca->pix_qrcode) {
            $qr = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd())))->writeString($cobranca->pix_copia_cola);
        }

        return view('cobrancas-associado.show', ['c' => $cobranca->load('tipo'), 'cfg' => CobrancaConfig::atual(), 'qrSvg' => $qr]);
    }
}
