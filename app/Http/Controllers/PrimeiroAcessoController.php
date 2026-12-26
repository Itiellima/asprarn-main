<?php

namespace App\Http\Controllers;

use App\Services\Acesso\PrimeiroAcesso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Primeiro acesso do associado sem senha: depois do CPF, confirma a data de nascimento da ficha */
class PrimeiroAcessoController extends Controller
{
    public function show(Request $r, PrimeiroAcesso $pa)
    {
        $cpf = session('primeiro_acesso_cpf');
        if (!$cpf) {
            return redirect()->route('login');
        }

        return view('auth.primeiro-acesso', ['semData' => $pa->semDataNaFicha($cpf), 'cpf' => substr($cpf, 0, 3) . '.***.***-' . substr($cpf, -2)]);
    }

    public function confirmar(Request $r, PrimeiroAcesso $pa)
    {
        $cpf = session('primeiro_acesso_cpf');
        if (!$cpf) {
            return redirect()->route('login');
        }
        $d = $r->validate(['nascimento' => ['required', 'date', 'before:today']], ['nascimento.required' => 'Informe a sua data de nascimento.']);
        if ($pa->semDataNaFicha($cpf)) {
            return back()->withErrors(['nascimento' => 'A sua ficha na ASPRA está sem a data de nascimento. Fale com a ASPRA pelo WhatsApp ou na sede.']);
        }
        $user = $pa->confirmar($cpf, $d['nascimento']);
        if (!$user) {
            return back()->withErrors(['nascimento' => 'A data de nascimento não confere com o cadastro da ASPRA. Confira ou fale com a ASPRA pelo WhatsApp.']);
        }
        session()->forget('primeiro_acesso_cpf');
        Auth::login($user);
        $r->session()->regenerate();

        return redirect()->route('senha.trocar');
    }
}
