<?php

namespace App\Http\Controllers\Convenios;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\ConvenioGuia;
use App\Models\ConvenioServico;
use App\Models\Empresa;
use App\Models\Plano;
use App\Models\User;
use App\Services\AuditoriaService;
use App\Services\Convenios\ConvenioService;
use App\Support\Opcoes;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Gestão dos convênios (Diretoria Social e Presidência): serviços e quem tem direito, guias, acesso das empresas */
class ConveniosController extends Controller
{
    public function __construct(private ConvenioService $servico)
    {
    }

    private function exigir(Request $request): void
    {
        abort_unless($this->servico->podeAutorizar($request->user()), 403, 'Convênios ficam com a Diretoria Social e a Presidência.');
    }

    public function index(Request $request)
    {
        $this->exigir($request);

        return view('convenios.index', [
            'empresas' => Empresa::with(['servicosConvenio', 'usuarios'])->orderBy('nome')->get(),
            'categorias' => Opcoes::de('categoria_associado'),
            'planos' => Plano::orderBy('nome')->get(['id', 'nome']),
            'pendentes' => ConvenioGuia::with(['servico', 'empresa', 'associado'])->where('status', 'pendente')->oldest()->get(),
            'mes' => ConvenioGuia::with(['servico', 'empresa'])->where('status', 'realizada')->where('realizada_em', '>=', now()->startOfMonth())->get()->groupBy('empresa_id'),
            'video' => \Illuminate\Support\Facades\Schema::hasColumn('reunioes', 'empresa_id') ? app(\App\Services\Video\ReuniaoService::class)->atendimentosPorEmpresa(now()->format('Y-m')) : collect(),
        ]);
    }

    public function salvarServico(Request $request, AuditoriaService $auditoria, ?ConvenioServico $convenioServico = null)
    {
        $this->exigir($request);
        $d = $request->validate([
            'empresa_id' => ['required', 'exists:empresas,id'], 'nome' => ['required', 'string', 'max:150'], 'descricao' => ['nullable', 'string', 'max:500'],
            'valor_tabela' => ['nullable', 'numeric', 'min:0'], 'valor_associado' => ['nullable', 'numeric', 'min:0'],
            'categorias' => ['array'], 'categorias.*' => ['string'], 'planos' => ['array'], 'planos.*' => ['integer', 'exists:planos,id'],
            'dependentes' => ['nullable', 'boolean'], 'exige_autorizacao' => ['nullable', 'boolean'], 'exige_em_dia' => ['nullable', 'boolean'],
            'limite_mes' => ['nullable', 'integer', 'min:1', 'max:100'], 'validade_dias' => ['required', 'integer', 'min:1', 'max:365'], 'ativo' => ['nullable', 'boolean'],
        ]);
        $dados = $d + ['categorias' => $d['categorias'] ?? [], 'planos' => array_map('intval', $d['planos'] ?? [])];
        foreach (['dependentes', 'exige_autorizacao', 'exige_em_dia', 'ativo'] as $b) {
            $dados[$b] = (bool) ($d[$b] ?? false);
        }
        $s = $convenioServico?->exists ? tap($convenioServico)->update($dados) : ConvenioServico::create($dados);
        $auditoria->registrar('configuracao_alterada', ['recurso_tipo' => 'ConvenioServico', 'recurso_id' => $s->id, 'recurso_descricao' => "Serviço de convênio: {$s->nome} ({$s->empresa?->nome})"]);

        return back()->with('success', "Serviço \"{$s->nome}\" salvo.");
    }

    public function salvarEmpresa(Request $request, Empresa $empresa)
    {
        $this->exigir($request);
        $d = $request->validate(['convenio_ativo' => ['nullable', 'boolean'], 'descricao_publica' => ['nullable', 'string', 'max:500']]);
        $empresa->forceFill(['convenio_ativo' => (bool) ($d['convenio_ativo'] ?? false), 'descricao_publica' => $d['descricao_publica'] ?? null])->save();

        return back()->with('success', "Convênio com {$empresa->nome} salvo.");
    }

    public function decidir(Request $request, ConvenioGuia $guia)
    {
        $d = $request->validate(['decisao' => ['required', 'in:autorizar,negar'], 'motivo' => ['nullable', 'string', 'max:300']]);
        try {
            $this->servico->decidir($request->user(), $guia, $d['decisao'] === 'autorizar', $d['motivo'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Guia ' . ($d['decisao'] === 'autorizar' ? 'autorizada' : 'negada') . '. O associado foi avisado.');
    }

    /** Login da empresa conveniada: só confirma as guias dela */
    public function criarAcessoEmpresa(Request $request, AuditoriaService $auditoria, Empresa $empresa)
    {
        $this->exigir($request);
        $d = $request->validate(['nome' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:255', 'unique:users,email']],
            ['email.unique' => 'Já existe um usuário com este e-mail.']);
        $u = User::create(['name' => trim($d['nome']), 'email' => mb_strtolower(trim($d['email'])), 'password' => Hash::make(Str::random(40))]);
        $u->forceFill(['empresa_id' => $empresa->id])->save();
        $u->syncRoles(['conveniado']);
        $token = Password::broker()->createToken($u);
        try {
            $u->sendPasswordResetNotification($token);
        } catch (\Throwable $e) {
            report($e);
        }
        $auditoria->registrar('acesso_criado', ['recurso_tipo' => 'User', 'recurso_id' => $u->id, 'recurso_descricao' => "Acesso da empresa conveniada {$empresa->nome}: {$u->name} ({$u->email})"]);

        return back()->with('success', "Acesso criado para {$u->name} ({$empresa->nome}). O link para criar a senha foi para {$u->email}.")
            ->with('linkAcesso', url(route('password.reset', ['token' => $token, 'email' => $u->email], false)));
    }

    public function revogarAcessoEmpresa(Request $request, AuditoriaService $auditoria, User $user)
    {
        $this->exigir($request);
        abort_unless($user->hasRole('conveniado'), 404);
        $user->syncRoles([]);
        $user->forceFill(['empresa_id' => null, 'password' => Hash::make(Str::random(40))])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $auditoria->registrar('configuracao_alterada', ['recurso_tipo' => 'User', 'recurso_id' => $user->id, 'recurso_descricao' => "Acesso de empresa conveniada retirado: {$user->name}"]);

        return back()->with('success', "Acesso de {$user->name} retirado.");
    }
}
