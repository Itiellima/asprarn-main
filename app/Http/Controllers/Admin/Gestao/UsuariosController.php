<?php

namespace App\Http\Controllers\Admin\Gestao;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Exceptions\AprovacaoException;
use App\Models\Regional;
use App\Services\AprovacaoService;

class UsuariosController extends Controller
{
    // Ordem de exibição (a mesma prioridade do dashboard) e o que cada perfil acessa
    public const PERFIS = [
        'presidente' => ['cor' => 'dark', 'descricao' => 'Presidente Executivo: acesso total, autoriza as ações sensíveis (senha master) e assina o balancete com o Diretor Financeiro'],
        'presidente_deliberativo' => ['cor' => 'dark', 'descricao' => 'Presidente do Conselho Deliberativo: autoriza sozinho as ações sensíveis e movimenta o financeiro (Estatuto, art. 14, §5º)'],
        'admin' => ['cor' => 'danger', 'descricao' => 'Acesso total, inclusive usuários e diretoria'],
        'moderador' => ['cor' => 'warning', 'descricao' => 'Administrativo: associados, documentos, configurações'],
        'financeiro' => ['cor' => 'info', 'descricao' => 'Pagamentos, planos e gestão financeira'],
        'conselho_fiscal' => ['cor' => 'primary', 'descricao' => 'Analisa, vota e assina a prestação de contas mensal'],
        'coordenador_juridico' => ['cor' => 'primary', 'descricao' => 'Jurídico: coordena o setor (vê todos os casos, inclusive sigilosos), distribui os casos, dá e tira os perfis da equipe jurídica e libera dados à IA. Só junto com o perfil de Advogado'],
        'advogado' => ['cor' => 'primary', 'descricao' => 'Jurídico: conduz os casos e assina as peças (precisa da OAB e da verificação em duas etapas)'],
        'estagiario' => ['cor' => 'primary', 'descricao' => 'Jurídico: trabalha nos casos; a peça só vale com a assinatura de um advogado'],
        'secretaria_juridica' => ['cor' => 'primary', 'descricao' => 'Jurídico: atendimento, triagem e documentos dos casos'],
        'comissao_eleitoral' => ['cor' => 'warning', 'descricao' => 'Votação: conduz eleições e consultas (folha de votação, zerésima, apuração)'],
        'associado' => ['cor' => 'success', 'descricao' => 'Carteirinha e os próprios dados'],
        'user' => ['cor' => 'secondary', 'descricao' => 'Sem acesso ao painel'],
    ];

    public function index()
    {
        $ordem = array_keys(self::PERFIS);
        $roles = Role::withCount('users')->get()
            ->sortBy(fn ($role) => in_array($role->name, $ordem) ? array_search($role->name, $ordem) : PHP_INT_MAX)
            ->values();

        $search = request('search');

        // Perfil inexistente na URL é ignorado (o scope role() lançaria erro)
        $perfil = request('perfil');
        if ($perfil !== 'sem-perfil' && !$roles->contains('name', $perfil)) {
            $perfil = null;
        }

        $users = User::query()
            ->with(['roles', 'associado'])
            ->when($search, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($perfil === 'sem-perfil', fn ($query) => $query->doesntHave('roles'))
            ->when($perfil && $perfil !== 'sem-perfil', fn ($query) => $query->role($perfil))
            ->orderBy('name')
            ->paginate(10);

        $perfis = self::PERFIS;
        $totalUsuarios = User::count();
        $semPerfil = User::doesntHave('roles')->count();

        $regionais = Regional::orderByDesc('matriz')->orderBy('nome')->get(['id', 'nome']);
        $precisaAutorizacao = app(AprovacaoService::class)->precisaAutorizacao(Auth::user());

        return view('usuarios.index', compact('users', 'roles', 'search', 'perfil', 'perfis', 'totalUsuarios', 'semPerfil', 'regionais', 'precisaAutorizacao'));
    }

    public function updateRole(Request $request, $id)
    {
        $dados = $request->validate([
            'roles' => 'array',
            'roles.*' => ['string', Rule::exists('roles', 'name')],
        ]);

        $user = User::findOrFail($id);
        $roles = array_values(array_unique($dados['roles'] ?? []));

        if ($user->getRoleNames()->sort()->values()->all() === collect($roles)->sort()->values()->all()) {
            return redirect()->back()->with('success', 'Nenhuma alteração nos perfis.');
        }

        $descricao = "alterar os perfis de {$user->name} para " . (implode(', ', $roles) ?: 'nenhum perfil');

        return $this->executarOuSolicitar('usuario_perfis', ['user_id' => $user->id, 'roles' => $roles], $descricao);
    }

    public function updateRegional(Request $request, $id)
    {
        $dados = $request->validate([
            'regional_id' => ['nullable', 'integer', Rule::exists('regionais', 'id')],
        ]);

        $user = User::findOrFail($id);
        $regionalId = $dados['regional_id'] ?? null;

        if ((int) $user->regional_id === (int) $regionalId) {
            return redirect()->back()->with('success', 'Nenhuma alteração na regional.');
        }

        $nome = $regionalId ? Regional::find($regionalId)->nome : 'todas as regionais (Sede)';

        return $this->executarOuSolicitar(
            'usuario_regional',
            ['user_id' => $user->id, 'regional_id' => $regionalId],
            "vincular {$user->name} a {$nome}"
        );
    }

    /** Cargo na diretoria da regional (Presidente, Vice, Tesoureiro, Secretário ou outro). Só informação; fica na auditoria. */
    public function updateRegionalCargo(Request $request, $id)
    {
        $dados = $request->validate(['regional_cargo' => ['nullable', 'string', 'max:60']]);
        $user = User::findOrFail($id);

        if ($user->regional_id === null || $user->regional?->matriz) {
            return redirect()->back()->with('error', 'Ligue o usuário a uma regional antes de informar o cargo nela.');
        }

        $user->forceFill(['regional_cargo' => trim((string) ($dados['regional_cargo'] ?? '')) ?: null])->save();

        return redirect()->back()->with('success', 'Cargo na regional atualizado.');
    }

    /** Cargo no Conselho Fiscal (Estatuto, arts. 41 e 44): define quem vota e quem desempata */
    public function updateConselhoCargo(Request $request, $id)
    {
        $dados = $request->validate([
            'conselho_cargo' => ['nullable', Rule::in(array_keys(\App\Support\Opcoes::de('cargo_conselho')))],
        ]);

        $user = User::findOrFail($id);

        if (!$user->hasRole('conselho_fiscal')) {
            return redirect()->back()->with('error', 'Dê primeiro o perfil conselho_fiscal a este usuário.');
        }

        $cargo = $dados['conselho_cargo'] ?? null;

        if ($user->conselho_cargo === $cargo) {
            return redirect()->back()->with('success', 'Nenhuma alteração no cargo.');
        }

        // Define quem vota a prestação de contas: passa pela autorização do presidente, como os perfis
        $nome = $cargo ? \App\Support\Opcoes::rotulo('cargo_conselho', $cargo) : 'sem cargo';

        return $this->executarOuSolicitar(
            'usuario_conselho_cargo',
            ['user_id' => $user->id, 'conselho_cargo' => $cargo],
            "alterar o cargo de {$user->name} no Conselho Fiscal para {$nome}"
        );
    }

    public function destroy($id)
    {
        $user = User::findOrFail($id);

        return $this->executarOuSolicitar('usuario_exclusao', ['user_id' => $user->id], "apagar o usuário {$user->name} ({$user->email})");
    }

    private function executarOuSolicitar(string $tipo, array $dados, string $descricao)
    {
        try {
            $mensagem = app(AprovacaoService::class)
                ->executarOuSolicitar($tipo, Auth::user(), $dados, $descricao, request('justificativa'));
        } catch (AprovacaoException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', $mensagem);
    }

    public function resetPassword($id)
    {
        $user = Auth::user();
        $usuario = User::with('associado')->findOrFail($id);

        // Só admin pode resetar a senha de outro admin
        if ($usuario->hasAnyRole(['admin', 'presidente', 'presidente_deliberativo']) && !$user->hasAnyRole(['admin', 'presidente', 'presidente_deliberativo'])) {
            return redirect()->back()->with('error', 'Apenas administradores podem resetar a senha de um administrador.');
        }

        if (!$usuario->associado) {
            return redirect()->back()->with('error', 'Este usuário não está vinculado a um associado.');
        }

        // Mesma senha padrão do cadastro: o CPF só com números, com troca exigida no próximo login
        $usuario->forceFill([
            'password' => Hash::make(preg_replace('/\D/', '', $usuario->associado->cpf)),
            'trocar_senha' => true,
        ])->save();

        return redirect()->back()->with('success', "Senha de {$usuario->name} resetada para o CPF do associado!");
    }

    /**
     * Presidência zera a verificação em duas etapas de um usuário que perdeu o código do aplicativo
     * (celular trocado, linha apagada ou confundida com a da instância de teste). A senha não muda.
     * No próximo login o sistema pede para configurar de novo, com QR Code novo. Fica na auditoria.
     */
    /** Liga/desliga: os acessos do cargo na Diretoria ficam em outra conta (a da equipe), não nesta conta pessoal */
    public function cargoEmOutraConta(Request $request, User $user, \App\Services\AuditoriaService $auditoria)
    {
        $user->forceFill(['cargo_em_outra_conta' => !$user->cargo_em_outra_conta])->save();
        $n = app(\App\Services\Protocolo\SetoresPorCargoService::class)->sincronizar($user);
        $auditoria->registrar('alterado', ['recurso_tipo' => 'User', 'recurso_id' => $user->id,
            'recurso_descricao' => $user->cargo_em_outra_conta ? "Acessos do cargo de {$user->name} passam a ficar só na conta da equipe" : "Acessos do cargo voltam para a conta {$user->email}"]);

        return back()->with('success', $user->cargo_em_outra_conta
            ? "Pronto: a conta {$user->email} fica só com o que é de associado ({$n} setor(es) retirado(s)). Setores marcados à mão pela Presidência continuam."
            : "Pronto: o cargo na Diretoria volta a dar acesso na conta {$user->email}.");
    }

    public function zerarDuasEtapas(Request $request, User $user, \App\Services\AuditoriaService $auditoria)
    {
        $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:300']], ['motivo.required' => 'Informe o motivo.', 'motivo.min' => 'Informe o motivo.']);

        if (!$user->two_factor_secret && !$user->two_factor_confirmed_at) {
            return back()->with('error', "{$user->name} não tem a verificação em duas etapas ativada.");
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'remember_token' => null, // derruba o "lembrar-me" dos aparelhos antigos
        ])->save();

        $auditoria->registrar('dois_fatores_zerado', [
            'recurso_tipo' => 'User',
            'recurso_id' => $user->id,
            'recurso_descricao' => "Verificação em duas etapas de {$user->name} ({$user->email})",
            'depois' => ['motivo' => $request->input('motivo')],
        ]);

        return back()->with('success', "Verificação em duas etapas de {$user->name} zerada. No próximo login ele configura de novo, com um QR Code novo.");
    }

    /** Perfis que a Presidência pode dar ao criar alguém da equipe que não é associado */
    public const PERFIS_EQUIPE = [
        'advogado' => 'Advogado(a)',
        'estagiario' => 'Estagiário(a)',
        'secretaria_juridica' => 'Secretaria jurídica',
        'moderador' => 'Secretaria / atendimento (moderador)',
        'financeiro' => 'Financeiro',
        'contador' => 'Contador (só leitura no financeiro, nas áreas liberadas)',
        'membro_setor' => 'Diretor / secretário / assessor / funcionário de setor (só os documentos do setor dele)',
    ];

    /**
     * Cria o usuário de quem trabalha na ASPRA sem ser associado (advogado contratado, estagiário, secretária...).
     * A pessoa cria a própria senha pelo link enviado ao e-mail; o link também aparece uma vez para a Presidência
     * repassar (ex.: pelo WhatsApp). Advogado com "atende na agenda" já entra em Jurídico → Advogados da agenda.
     */
    public function criarEquipe(Request $request, \App\Services\AuditoriaService $auditoria)
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'min:5', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'perfil' => ['required', 'in:' . implode(',', array_keys(self::PERFIS_EQUIPE))],
            'oab' => ['nullable', 'required_if:perfil,advogado', 'string', 'max:20'],
            'oab_uf' => ['nullable', 'string', 'size:2'],
            'telefone' => ['nullable', 'string', 'max:20'],
            'cpf' => ['nullable', 'string', 'max:14'],
            'agenda' => ['nullable', 'boolean'],
        ], [
            'email.unique' => 'Já existe um usuário com este e-mail. Procure-o na lista e marque o perfil.',
            'oab.required_if' => 'Informe o número da OAB do advogado.',
        ]);

        // Se a pessoa já é associada (pelo CPF ou pelo e-mail da ficha), a conta nasce ligada à ficha dela
        $email = mb_strtolower(trim($dados['email']));
        $cpf = preg_replace('/\D/', '', (string) ($dados['cpf'] ?? ''));
        $associado = \App\Models\Associado::withoutGlobalScopes()
            ->where(fn ($q) => $q->when(strlen($cpf) === 11, fn ($q) => $q->whereIn('cpf', [$cpf, vsprintf('%s%s%s.%s%s%s.%s%s%s-%s%s', str_split($cpf))]))
                ->orWhereHas('contato', fn ($c) => $c->whereRaw('LOWER(email) = ?', [$email])))
            ->with('user')->first();
        if ($associado?->user) {
            return back()->withInput()->withErrors(['cpf' => "{$associado->nome} é associado e já tem acesso ({$associado->user->email}). Procure-o na lista abaixo e marque o perfil."]);
        }

        $usuario = DB::transaction(function () use ($dados, $email, $associado) {
            $u = User::create([
                'name' => $associado?->nome ?? trim($dados['nome']),
                'email' => $email,
                'password' => Hash::make(Str::random(40)), // ninguém conhece: a pessoa cria a dela pelo link
                'associado_id' => $associado?->id,
                'oab' => $dados['oab'] ?? null,
                'oab_uf' => isset($dados['oab']) ? strtoupper($dados['oab_uf'] ?? 'RN') : null,
            ]);
            $u->syncRoles($associado ? [$dados['perfil'], 'associado', 'user'] : [$dados['perfil']]);

            if ($dados['perfil'] === 'advogado' && !empty($dados['agenda'])) {
                \App\Models\Advogado::create([
                    'nome' => $u->name, 'oab' => trim(($u->oab_uf ?? 'RN') . ' ' . $u->oab), 'email' => $u->email,
                    'telefone' => $dados['telefone'] ?? null, 'ativo' => true, 'user_id' => $u->id,
                ]);
            }

            return $u;
        });

        $auditoria->registrar('equipe_criada', [
            'recurso_tipo' => 'User', 'recurso_id' => $usuario->id,
            'recurso_descricao' => "{$usuario->name} ({$usuario->email}) – " . self::PERFIS_EQUIPE[$dados['perfil']],
            'depois' => ['perfil' => $dados['perfil'], 'oab' => $usuario->oab ? "{$usuario->oab_uf} {$usuario->oab}" : null],
        ]);

        return back()->with('success', "Usuário de {$usuario->name} criado como " . self::PERFIS_EQUIPE[$dados['perfil']]
                . ($associado ? ', ligado à ficha de associado dele(a).' : '.'))
            ->with('linkAcesso', ['nome' => $usuario->name, 'email' => $usuario->email, 'url' => $this->enviarLinkDeAcesso($usuario)]);
    }

    /** Novo link para criar a senha (o anterior vale 60 minutos) – para quem é da equipe e não é associado */
    public function reenviarAcesso(User $user, \App\Services\AuditoriaService $auditoria)
    {
        $url = $this->enviarLinkDeAcesso($user);
        $auditoria->registrar('acesso_reenviado', ['recurso_tipo' => 'User', 'recurso_id' => $user->id, 'recurso_descricao' => "{$user->name} ({$user->email})"]);

        return back()->with('success', "Novo link de acesso enviado para {$user->email}.")
            ->with('linkAcesso', ['nome' => $user->name, 'email' => $user->email, 'url' => $url]);
    }

    /** Gera o link de "criar senha", manda para o e-mail da pessoa (pelo n8n, como a recuperação de senha) e devolve o link */
    private function enviarLinkDeAcesso(User $user): string
    {
        $token = \Illuminate\Support\Facades\Password::broker()->createToken($user);
        try {
            $user->sendPasswordResetNotification($token);
        } catch (\Throwable $e) {
            report($e); // sem e-mail, a Presidência ainda tem o link na tela para repassar
        }

        return url(route('password.reset', ['token' => $token, 'email' => $user->email], false));
    }
}
