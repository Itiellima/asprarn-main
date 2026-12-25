<?php

namespace App\Services\Acesso;

use App\Models\Associado;
use App\Models\User;
use App\Services\AuditoriaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Login por e-mail OU CPF. O associado que ainda não tem senha entra com o CPF no usuário e na senha:
 * o sistema cria a conta dele na hora e obriga a trocar a senha antes de qualquer outra tela.
 */
class PrimeiroAcesso
{
    /** E-mail provisório de quem não tem e-mail válido na ficha (ele informa um na troca de senha) */
    public const DOMINIO_PROVISORIO = 'sem-email.asprarn.com.br';

    public static function ehCpf(string $login): bool
    {
        return !str_contains($login, '@') && strlen(preg_replace('/\D/', '', $login)) === 11;
    }

    public function autenticar(string $login, string $senha): ?User
    {
        $login = trim($login);
        if (!self::ehCpf($login)) {
            $user = User::whereRaw('LOWER(email) = ?', [mb_strtolower($login)])->first();

            return $user && Hash::check($senha, $user->password) ? $user : null;
        }

        $cpf = preg_replace('/\D/', '', $login);
        $associado = Associado::withoutGlobalScopes()->where('cpf', $cpf)->first();
        if (!$associado) {
            return null;
        }
        $user = User::where('associado_id', $associado->id)->orderBy('id')->first();
        if ($user) {
            return Hash::check($senha, $user->password) ? $user : null;
        }

        // Sem conta: primeiro acesso só com o CPF como senha, e só para associado ativo
        if ($associado->desfiliado_em || preg_replace('/\D/', '', $senha) !== $cpf) {
            return null;
        }

        return DB::transaction(function () use ($associado, $cpf) {
            $email = mb_strtolower(trim((string) $associado->contato?->email));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
                $email = $cpf . '@' . self::DOMINIO_PROVISORIO;
            }
            $user = User::create(['name' => $associado->nome, 'email' => $email, 'password' => Hash::make($cpf), 'associado_id' => $associado->id]);
            $user->forceFill(['trocar_senha' => true])->save();
            $user->syncRoles(['associado', 'user']);
            app(AuditoriaService::class)->registrar('acesso_criado', ['recurso_tipo' => 'Associado', 'recurso_id' => $associado->id,
                'recurso_descricao' => "Primeiro acesso de {$associado->nome} pelo CPF"], $user);

            return $user;
        });
    }

    public static function emailProvisorio(?string $email): bool
    {
        return str_ends_with((string) $email, '@' . self::DOMINIO_PROVISORIO);
    }
}
