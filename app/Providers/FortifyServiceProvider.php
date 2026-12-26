<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Sem createUsersUsing: o cadastro do Fortify está desligado (config/fortify.php);
        // o login do associado nasce no Associado\CadastroController
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        // Login por e-mail ou CPF. Associado sem senha entra com o CPF (usuário e senha) e a conta é criada na hora;
        // quem entra com a senha padrão (CPF) é obrigado a trocá-la
        Fortify::authenticateUsing(function (Request $request) {
            $user = app(\App\Services\Acesso\PrimeiroAcesso::class)->autenticar((string) $request->input(Fortify::username()), (string) $request->input('password'));

            if (!$user) {
                return null;
            }

            if ($user->senhaEhCpf($request->input('password')) && !$user->trocar_senha) {
                $user->forceFill(['trocar_senha' => true])->save();
            }

            return $user;
        });

        RateLimiter::for('login', function (Request $request) {
            $login = (string) $request->input(Fortify::username());
            $login = \App\Services\Acesso\PrimeiroAcesso::ehCpf($login) ? preg_replace('/\D/', '', $login) : $login; // CPF com ou sem pontos conta junto
            $throttleKey = Str::transliterate(Str::lower($login).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
    }
}
