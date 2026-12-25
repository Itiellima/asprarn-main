<?php

namespace App\Http\Controllers\Juridico;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditoriaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Equipe do Jurídico: quem tem cada perfil e a OAB (sai na assinatura das peças).
 * O(A) Coordenador(a) Jurídico(a) e as Presidências dão e tiram os perfis da equipe
 * (advogado, estagiário, secretaria jurídica) direto aqui, com registro na auditoria.
 * O perfil de Coordenador(a) só a Presidência dá, em Administração → Controle de Acesso.
 */
class EquipeController extends Controller
{
    /** Contas que a coordenação não altera: Presidências, admin e outro(a) coordenador(a) */
    private const INTOCAVEIS = ['presidente', 'presidente_deliberativo', 'admin', 'coordenador_juridico'];

    public function index(Request $request)
    {
        return view('juridico.equipe', [
            'usuarios' => User::role(['coordenador_juridico', ...array_keys(User::PERFIS_EQUIPE_JURIDICA)])->with('roles')->orderBy('name')->get(),
            'podeGerir' => $request->user()->gestorDoSetorJuridico(),
            'perfis' => User::PERFIS_EQUIPE_JURIDICA,
        ]);
    }

    public function update(Request $request, User $usuario)
    {
        abort_unless($usuario->hasAnyRole(array_keys(User::PERFIS_EQUIPE_JURIDICA)), 404);

        $d = $request->validate([
            'oab' => [$usuario->ehAdvogado() ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\-]+$/'],
            'oab_uf' => ['nullable', 'string', 'size:2', 'alpha'],
        ], [
            'oab.required' => 'Advogado precisa ter o número da OAB (sai na assinatura das peças).',
            'oab.regex' => 'Use só números, letras, ponto ou traço no número da OAB.',
        ]);

        $usuario->update(['oab' => $this->oab($d['oab'] ?? null), 'oab_uf' => !empty($d['oab']) ? strtoupper($d['oab_uf'] ?? 'RN') : null]);

        return back()->with('success', "OAB de {$usuario->name} atualizada.");
    }

    /** Inclui alguém na equipe: conta que já existe (pelo e-mail) ou conta nova, que cria a senha pelo link */
    public function incluir(Request $request, AuditoriaService $auditoria)
    {
        $d = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'perfil' => ['required', Rule::in(array_keys(User::PERFIS_EQUIPE_JURIDICA))],
            'nome' => ['nullable', 'string', 'min:5', 'max:255'],
            'oab' => ['nullable', 'required_if:perfil,advogado', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\-]+$/'],
            'oab_uf' => ['nullable', 'string', 'size:2', 'alpha'],
        ], ['oab.required_if' => 'Informe o número da OAB do advogado.']);

        $email = mb_strtolower(trim($d['email']));
        $rotulo = User::PERFIS_EQUIPE_JURIDICA[$d['perfil']];
        $usuario = User::whereRaw('LOWER(email) = ?', [$email])->first();
        $link = null;

        if ($usuario) {
            if ($erro = $this->bloqueio($request->user(), $usuario)) {
                return back()->withInput()->with('error', $erro);
            }
            if ($usuario->hasRole($d['perfil'])) {
                return back()->with('success', "{$usuario->name} já é {$rotulo}.");
            }
            $antes = $usuario->getRoleNames()->sort()->implode(', ');
            DB::transaction(function () use ($usuario, $d) {
                $usuario->assignRole($d['perfil']);
                if ($d['perfil'] === 'advogado') {
                    $usuario->update(['oab' => $this->oab($d['oab']), 'oab_uf' => strtoupper($d['oab_uf'] ?? 'RN')]);
                }
            });
        } else {
            if (empty($d['nome'])) {
                return back()->withInput()->with('error', 'Não há conta com este e-mail. Informe o nome completo para criar a conta da pessoa.');
            }
            $antes = '(conta nova)';
            $usuario = DB::transaction(function () use ($d, $email) {
                $u = User::create([
                    'name' => trim($d['nome']), 'email' => $email,
                    'password' => Hash::make(Str::random(40)), // ninguém conhece: a pessoa cria a dela pelo link
                    'oab' => $d['perfil'] === 'advogado' ? $this->oab($d['oab']) : null,
                    'oab_uf' => $d['perfil'] === 'advogado' ? strtoupper($d['oab_uf'] ?? 'RN') : null,
                ]);
                $u->assignRole($d['perfil']);

                return $u;
            });
            $link = $this->linkDeAcesso($usuario);
        }

        $auditoria->registrar('perfis_alterados', [
            'recurso_tipo' => 'User', 'recurso_id' => $usuario->id,
            'recurso_descricao' => "Equipe do Jurídico: {$usuario->name} ({$usuario->email}) incluído(a) como {$rotulo} pela coordenação",
            'antes' => ['perfis' => $antes ?: '(nenhum)'], 'depois' => ['perfis' => $usuario->fresh()->getRoleNames()->sort()->implode(', ')],
        ], $request->user());

        $volta = back()->with('success', "{$usuario->name} agora é {$rotulo}.");

        return $link ? $volta->with('linkAcesso', ['nome' => $usuario->name, 'email' => $usuario->email, 'url' => $link]) : $volta;
    }

    /** Tira um perfil do Jurídico (a conta continua; só perde o acesso daquele perfil) */
    public function retirar(Request $request, User $usuario, string $perfil, AuditoriaService $auditoria)
    {
        abort_unless(array_key_exists($perfil, User::PERFIS_EQUIPE_JURIDICA), 404);
        if ($erro = $this->bloqueio($request->user(), $usuario)) {
            return back()->with('error', $erro);
        }
        if (!$usuario->hasRole($perfil)) {
            return back();
        }

        $antes = $usuario->getRoleNames()->sort()->implode(', ');
        $usuario->removeRole($perfil);
        // Quem deixou a equipe deixa de ser responsável pelos casos (a coordenação redistribui)
        $casos = 0;
        if (!$usuario->fresh()->ehEquipeJuridica()) {
            $casos = DB::table('jur_caso_responsaveis')->where('user_id', $usuario->id)->delete();
        }

        $auditoria->registrar('perfis_alterados', [
            'recurso_tipo' => 'User', 'recurso_id' => $usuario->id,
            'recurso_descricao' => "Equipe do Jurídico: retirado o perfil " . User::PERFIS_EQUIPE_JURIDICA[$perfil] . " de {$usuario->name} pela coordenação"
                . ($casos ? " (saiu de {$casos} caso(s))" : ''),
            'antes' => ['perfis' => $antes ?: '(nenhum)'], 'depois' => ['perfis' => $usuario->fresh()->getRoleNames()->sort()->implode(', ') ?: '(nenhum)'],
        ], $request->user());

        return back()->with('success', "Perfil " . User::PERFIS_EQUIPE_JURIDICA[$perfil] . " retirado de {$usuario->name}."
            . ($casos ? " Ele(a) saiu de {$casos} caso(s): redistribua em Casos." : ''));
    }

    /** Regras de quem a coordenação pode alterar */
    private function bloqueio(User $ator, User $alvo): ?string
    {
        if ($ator->is($alvo)) {
            return 'Você não pode alterar os seus próprios perfis. Peça à Presidência.';
        }
        if (!$ator->gestorJuridico() && $alvo->hasAnyRole(self::INTOCAVEIS)) {
            return "Os perfis de {$alvo->name} só a Presidência altera (Administração → Controle de Acesso).";
        }

        return null;
    }

    /** Guarda só os números (ex.: 18.314 -> 18314); com letra (1234-A) fica como está */
    private function oab(?string $oab): ?string
    {
        if ($oab !== null && preg_match('/^[\d.]+$/', $oab)) {
            $oab = str_replace('.', '', $oab);
        }

        return $oab ?: null;
    }

    /** Link de "criar senha" para a conta nova (vai ao e-mail e aparece uma vez na tela, para repassar) */
    private function linkDeAcesso(User $user): string
    {
        $token = \Illuminate\Support\Facades\Password::broker()->createToken($user);
        try {
            $user->sendPasswordResetNotification($token);
        } catch (\Throwable $e) {
            report($e);
        }

        return url(route('password.reset', ['token' => $token, 'email' => $user->email], false));
    }
}
