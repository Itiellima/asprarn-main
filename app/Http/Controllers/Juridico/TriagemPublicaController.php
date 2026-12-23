<?php

namespace App\Http\Controllers\Juridico;

use App\Http\Controllers\Controller;
use App\Models\Juridico\Triagem;
use App\Services\Juridico\CasoService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Página que o associado abre pelo link (sem login): confirma o CPF, responde as perguntas,
 * conta o caso e envia os documentos pedidos. O link vale por um prazo e para um associado só.
 */
class TriagemPublicaController extends Controller
{
    public function __construct(private CasoService $servico)
    {
    }

    public function inicio(Request $request, string $token)
    {
        $t = $this->triagem($token);
        if ($t && !$t->aberta_em) {
            $t->update(['aberta_em' => now()]);
        }

        return view('juridico.triagem.publica', [
            't' => $t,
            'token' => $token,
            'confirmado' => $t && $request->session()->get("triagem_ok_{$t->id}") === true,
        ]);
    }

    public function confirmar(Request $request, string $token)
    {
        $t = $this->triagem($token);
        abort_unless($t && $t->valida(), 404);

        $chave = 'triagem-cpf:' . $t->id . ':' . $request->ip();
        if (RateLimiter::tooManyAttempts($chave, 5)) {
            return back()->with('error', 'Muitas tentativas. Aguarde alguns minutos e tente de novo.');
        }

        if (!$this->servico->conferirIdentidade($t, (string) $request->input('cpf'))) {
            RateLimiter::hit($chave, 600);

            return back()->with('error', 'O CPF não confere com o cadastro deste pedido.');
        }

        $request->session()->put("triagem_ok_{$t->id}", true);

        return redirect()->route('juridico.triagem.inicio', $token);
    }

    public function responder(Request $request, string $token)
    {
        $t = $this->triagem($token);
        abort_unless($t && $request->session()->get("triagem_ok_{$t->id}") === true, 403);

        $request->validate([
            'respostas' => ['nullable', 'array'],
            'depoimento' => ['nullable', 'string', 'max:20000'],
            'docs' => ['nullable', 'array'],
            'docs.*' => ['nullable', 'file', 'max:' . (config('juridico.max_upload_mb') * 1024)],
            'extras' => ['nullable', 'array', 'max:10'],
            'extras.*' => ['file', 'max:' . (config('juridico.max_upload_mb') * 1024)],
            'aceite' => ['accepted'],
        ], ['aceite.accepted' => 'Confirme que as informações são verdadeiras.']);

        // docs[i] corresponde ao i-ésimo documento exigido
        $exigidos = $t->caso->tipo->documentos_exigidos ?? [];
        $arquivos = [];
        foreach ((array) $request->file('docs', []) as $i => $arq) {
            if ($arq && isset($exigidos[$i])) {
                $arquivos[$exigidos[$i]] = $arq;
            }
        }

        try {
            $this->servico->responderTriagem($t, (array) $request->input('respostas', []), $request->input('depoimento'), $arquivos, (array) $request->file('extras', []));
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $request->session()->forget("triagem_ok_{$t->id}");

        return redirect()->route('juridico.triagem.inicio', $token)->with('success', 'Recebemos suas informações. O jurídico da ASPRA vai analisar e entrar em contato.');
    }

    private function triagem(string $token): ?Triagem
    {
        return strlen($token) === 40 ? $this->servico->triagemPorToken($token) : null;
    }
}
