<?php

namespace App\Http\Controllers\Juridico;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Equipe do jurídico: mostra quem tem cada perfil e guarda a OAB (sai na assinatura das peças).
 * Os perfis em si são dados em Administração → Controle de Acesso, que passa pela autorização do presidente.
 */
class EquipeController extends Controller
{
    public function index()
    {
        return view('juridico.equipe', [
            'usuarios' => User::role(['advogado', 'estagiario', 'secretaria_juridica'])->with('roles')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, User $usuario)
    {
        abort_unless($usuario->hasAnyRole(['advogado', 'estagiario', 'secretaria_juridica']), 404);

        $d = $request->validate([
            'oab' => [$usuario->ehAdvogado() ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\-]+$/'],
            'oab_uf' => ['nullable', 'string', 'size:2', 'alpha'],
        ], [
            'oab.required' => 'Advogado precisa ter o número da OAB (sai na assinatura das peças).',
            'oab.regex' => 'Use só números, letras, ponto ou traço no número da OAB.',
        ]);

        // Guarda só os números (ex.: 18.314 -> 18314); com letra (1234-A) fica como está
        $oab = $d['oab'] ?? null;
        if ($oab !== null && preg_match('/^[\d.]+$/', $oab)) {
            $oab = str_replace('.', '', $oab);
        }

        $usuario->update(['oab' => $oab, 'oab_uf' => $oab ? strtoupper($d['oab_uf'] ?? 'RN') : null]);

        return back()->with('success', "OAB de {$usuario->name} atualizada.");
    }
}
