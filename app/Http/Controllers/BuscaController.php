<?php

namespace App\Http\Controllers;

use App\Services\Busca\BuscaService;
use Illuminate\Http\Request;

/** Caixa "O que você quer fazer?" do painel (equipe). É POST para nome e CPF procurados não ficarem no endereço nem nos registros do servidor. */
class BuscaController extends Controller
{
    public function __invoke(Request $request, BuscaService $busca)
    {
        $d = $request->validate(['texto' => ['required', 'string', 'max:150']]);

        return response()->json(['grupos' => $busca->painel($request->user(), $d['texto'])]);
    }
}
