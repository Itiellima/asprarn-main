<?php

namespace App\Http\Controllers\Associado;

use App\Http\Controllers\Controller;
use App\Actions\Fortify\PasswordValidationRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class TrocarSenhaController extends Controller
{
    use PasswordValidationRules;

    // Tela de troca obrigatória da senha padrão
    public function show(Request $request)
    {
        if (!$request->user()->trocar_senha) {
            return redirect()->route('dashboard');
        }

        return view('auth.trocar-senha', ['pedirEmail' => \App\Services\Acesso\PrimeiroAcesso::emailProvisorio($request->user()->email)]);
    }

    public function update(Request $request)
    {
        $user = $request->user();

        $pedirEmail = \App\Services\Acesso\PrimeiroAcesso::emailProvisorio($user->email);
        $request->validate([
            'email' => $pedirEmail ? ['nullable', 'email', 'max:190', \Illuminate\Validation\Rule::unique('users', 'email')->ignore($user->id)] : ['nullable'],
            'password' => array_merge($this->passwordRules(), [
                function ($attribute, $value, $fail) use ($user) {
                    if ($user->senhaEhCpf($value)) {
                        $fail('A nova senha não pode ser o seu CPF.');
                    }
                },
            ]),
        ], [
            'password.required' => 'Informe a nova senha.',
            'password.confirmed' => 'A confirmação não confere com a nova senha.',
            'password.min' => 'A senha deve ter pelo menos :min caracteres.',
            'email.unique' => 'Este e-mail já é usado por outra conta.',
        ]);
        if ($pedirEmail && $request->filled('email')) {
            $user->forceFill(['email' => mb_strtolower(trim($request->input('email')))]);
        }

        $user->forceFill([
            'password' => Hash::make($request->input('password')),
            'trocar_senha' => false,
        ])->save();

        return redirect()->route('dashboard')->with('msg', 'Senha alterada com sucesso!');
    }
}
