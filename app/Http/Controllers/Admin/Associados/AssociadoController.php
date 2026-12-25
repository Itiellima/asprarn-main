<?php

namespace App\Http\Controllers\Admin\Associados;

use App\Exceptions\AprovacaoException;
use App\Services\AprovacaoService;

use App\Http\Controllers\Controller;
use App\Http\Requests\Associado\AssociadoRequest;
use App\Http\Requests\Associado\UpdateAssociadoRequest;
use App\Models\AcaoJudicial;
use App\Models\Associado;
use App\Models\Contato;
use App\Models\DadosBancarios;
use App\Models\Endereco;
use App\Models\Opm;
use App\Models\Regional;
use App\Models\Situacao;
use App\Models\User;
use App\Services\IbgeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Associados no painel (admin/moderador): lista, ficha, edição, exclusão e reset de senha.
 * Cadastro, carteirinha, foto e "Meus Dados" ficam em Controllers/Associado/.
 */
class AssociadoController extends Controller
{
    // view todos os associados
    public function index()
    {
        $search = request('search');

        $cidades = Associado::with('endereco')
            ->get()
            ->pluck('endereco.cidade')
            ->unique()
            ->sort()
            ->values();

        $opms = Associado::select('opm')
            ->pluck('opm')
            ->unique()
            ->sort()
            ->values();

        $associados = Associado::query()
            ->with(['endereco', 'situacoes'])

            // Filtro por texto
            ->when(request('search'), function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('nome', 'like', "%{$search}%")
                        ->orWhere('cpf', 'like', "%{$search}%")
                        ->orWhere('matricula', 'like', "%{$search}%");
                });
            })

            // Filtro por cidade
            ->when(request('cidade'), function ($query, $cidade) {
                $query->whereHas('endereco', function ($q) use ($cidade) {
                    $q->where('cidade', $cidade);
                });
            })

            // Filtro por OPM
            ->when(request('opm'), function ($query, $opm) {
                $query->where('opm', $opm);
            })

            // Filtro por regional ("sem" = associados sem regional definida)
            ->when(request('regional'), function ($query, $regional) {
                $regional === 'sem'
                    ? $query->whereNull('associados.regional_id')
                    : $query->where('associados.regional_id', (int) $regional);
            })

            // Filtro por situação
            ->when(request('situacao'), function ($query, $situacao_id) {
                $query->whereHas('situacoes', function ($q) use ($situacao_id) {
                    $q->where('situacoes.id', $situacao_id);
                });
            })

            ->paginate(12)
            ->appends(request()->query()); // mantém filtros na paginação

        $totalAssociados = Associado::count();
        $situacoes = Situacao::all();
        $acoes = AcaoJudicial::all();

        // Quem é de uma regional só vê a própria (o filtro global já restringe a lista)
        $regionais = Auth::user()->veTodasRegionais()
            ? Regional::orderByDesc('matriz')->orderBy('nome')->get()
            : collect();

        return view('associado.index', ['associados' => $associados, 'search' => $search, 'totalAssociados' => $totalAssociados, 'cidades' => $cidades, 'opms' => $opms, 'situacoes' => $situacoes, 'acoes' => $acoes, 'regionais' => $regionais]);
    }

    // view detalhes informaçoes
    public function show($id)
    {
        $associado = Associado::with([
            'endereco',
            'contato',
            'dadosBancarios',
            'historicoSituacoes',
            'mensalidades',
            'acoesJudiciais',
            'situacoes',
            'atendimentos' => fn ($q) => $q->with('advogado:id,nome')->orderByDesc('data_hora'),
        ])->findOrFail($id);

        $contato = $associado->contato ?? new Contato();
        $endereco = $associado->endereco ?? new Endereco();
        $dadosBancarios = $associado->dadosBancarios ?? new DadosBancarios();

        $situacoes = Situacao::all();
        $acoes = AcaoJudicial::all();

        return view('associado.show', compact('associado', 'contato', 'endereco', 'dadosBancarios', 'situacoes', 'acoes'));
    }

    // view edição do associado (mesmo formulário do cadastro)
    public function edit($id, IbgeService $ibge)
    {
        $associado = Associado::findOrFail($id);
        $ufs = $ibge->estados();
        $opms = Opm::orderBy('nome')->get();
        $regionais = Regional::orderByDesc('matriz')->orderBy('nome')->get();

        return view('associado.create', compact('associado', 'ufs', 'opms', 'regionais'));
    }

    public function update(UpdateAssociadoRequest $request, $id)
    {
        $associado = Associado::with(['endereco', 'contato', 'dadosBancarios', 'comoNosEncontrou'])->findOrFail($id);

        DB::beginTransaction();
        try {
            $associado->update($request->only(AssociadoRequest::DADOS_PESSOAIS));

            // Regional: quem é de uma regional não tira o associado da própria regional
            if ($request->has('regional_id') && Auth::user()->veTodasRegionais()) {
                $associado->forceFill(['regional_id' => $request->input('regional_id') ?: null])->save();
            }

            // Categoria (Estatuto, arts. 50 a 52): define quem vota. Fora do fillable para o cadastro público não mexer.
            if ($request->filled('categoria') && array_key_exists($request->input('categoria'), \App\Support\Opcoes::de('categoria_associado'))) {
                $associado->forceFill(['categoria' => $request->input('categoria')])->save();
            }

            $associado->endereco()->updateOrCreate(
                ['associado_id' => $associado->id],
                $request->only(AssociadoRequest::ENDERECO)
            );

            $associado->contato()->updateOrCreate(
                ['associado_id' => $associado->id],
                $request->only(AssociadoRequest::CONTATO)
            );

            // O e-mail da ficha é também o login: mantém os dois iguais (o perfil faz o caminho inverso)
            $loginAlterado = false;
            if ($associado->user && $request->filled('email') && $request->email !== $associado->user->email) {
                $associado->user->forceFill(['email' => $request->email])->save();
                $loginAlterado = true;
            }

            $associado->dadosBancarios()->updateOrCreate(
                ['associado_id' => $associado->id],
                $request->only(AssociadoRequest::DADOS_BANCARIOS)
            );

            $associado->comoNosEncontrou()->updateOrCreate(
                ['associado_id' => $associado->id],
                [
                    'nome' => $request->input('nome'),
                    'descricao' => $request->input('como_nos_encontrou_descricao'),
                    'indicacao' => $request->input('como_nos_encontrou_indicacao'),
                ]
            );

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Erro ao atualizar associado')->withInput();
        }

        $mensagem = 'Associado alterado com sucesso!';
        if ($loginAlterado) {
            $mensagem .= ' O e-mail de login também foi alterado.';
        }

        return redirect()->route('associado.show', $associado->id)->with('msg', $mensagem);
    }

    // Deletar associado
    public function destroy($id)
    {
        $associado = Associado::findOrFail($id);

        // Apagar associado é ação sensível: sem ser o presidente, vira pedido de autorização
        try {
            $mensagem = app(AprovacaoService::class)->executarOuSolicitar(
                'associado_exclusao',
                Auth::user(),
                ['associado_id' => $associado->id],
                "apagar o associado {$associado->descricaoAuditoria()}",
                request('justificativa')
            );
        } catch (AprovacaoException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e); // detalhe técnico vai para o log, não para a tela
            return redirect()->back()->with('error', 'Erro ao deletar associado. Tente novamente.');
        }

        if (Associado::withoutGlobalScope('regional')->whereKey($id)->exists()) {
            return redirect()->back()->with('success', $mensagem);
        }

        return redirect('/associado')->with('msg', 'Associado deletado com sucesso!');
    }

    public function resetPassword($id)
    {
        $user = Auth::user();

        $associado = Associado::findOrFail($id);

        // Só admin pode resetar a senha de outro admin
        if ($associado->user && $associado->user->hasAnyRole(['admin', 'presidente', 'presidente_deliberativo']) && !$user->hasAnyRole(['admin', 'presidente', 'presidente_deliberativo'])) {
            return redirect()->back()->with('error', 'Apenas administradores podem resetar a senha de um administrador.');
        }

        $cpf = preg_replace('/\D/', '', $associado->cpf);

        if (!$associado->user) {
            // Sem conta ainda (ex.: veio da carga da planilha antiga): cria o acesso
            return $this->criarAcesso(request(), $associado->id, app(\App\Services\AuditoriaService::class));
        }

        $associado->user->forceFill(['password' => Hash::make($cpf), 'trocar_senha' => true])->save();

        return redirect()->back()->with('success', 'Senha resetada para o CPF do associado.');
    }

    /**
     * Cria o login de um associado que ainda não tem conta (os que vieram da carga da planilha antiga não têm).
     * E-mail da ficha (ou o informado), CPF como senha inicial e troca obrigatória no primeiro acesso.
     * Depois disso ele aparece em Controle de Acesso, onde se dão os perfis (advogado, estagiário...).
     */
    public function criarAcesso(Request $request, $id, \App\Services\AuditoriaService $auditoria)
    {
        $associado = Associado::with('contato', 'user')->findOrFail($id);

        if ($associado->user) {
            return back()->with('error', "{$associado->nome} já tem acesso ao sistema ({$associado->user->email}).");
        }

        $email = mb_strtolower(trim((string) ($request->input('email') ?: $associado->contato?->email)));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return back()->with('error', 'A ficha não tem um e-mail válido. Corrija o e-mail em Editar e tente de novo.');
        }
        if (User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
            return back()->with('error', "O e-mail {$email} já é o login de outra conta. Use outro e-mail na ficha.");
        }

        $usuario = User::create([
            'name' => $associado->nome,
            'email' => $email,
            'password' => Hash::make(preg_replace('/\D/', '', (string) $associado->cpf)),
            'associado_id' => $associado->id,
        ]);
        $usuario->forceFill(['trocar_senha' => true])->save();
        $usuario->syncRoles(['associado', 'user']);

        $auditoria->registrar('acesso_criado', [
            'recurso_tipo' => 'Associado', 'recurso_id' => $associado->id,
            'recurso_descricao' => "Acesso de {$associado->nome} ({$email})",
        ]);

        return back()->with('success', "Acesso criado para {$associado->nome}: login {$email}, senha inicial o CPF (só números), com troca no primeiro acesso.");
    }
}
