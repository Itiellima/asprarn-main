<?php

namespace App\Http\Controllers\Juridico;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\Juridico\Caso;
use App\Models\Juridico\Modelo;
use App\Models\Juridico\TipoCaso;
use App\Models\User;
use App\Services\Juridico\CasoService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CasoController extends Controller
{
    public function __construct(private CasoService $servico)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($this->servico->ehEquipe($user), 403);
        $q = trim((string) $request->q);

        $consulta = $this->servico->visiveis($user)->with('tipo', 'associados:id,nome', 'responsaveis:id,name')
            ->when($request->filled('etapa'), fn ($c) => $c->where('etapa', $request->etapa))
            ->when($request->filled('categoria'), fn ($c) => $c->where('categoria', $request->categoria))
            ->when($request->boolean('meus'), fn ($c) => $c->whereHas('responsaveis', fn ($r) => $r->whereKey($user->id)))
            ->when($q !== '', fn ($c) => $c->where(fn ($c) => $c->where('numero', 'like', "%{$q}%")->orWhere('titulo', 'like', "%{$q}%")
                ->orWhere('numero_processo', 'like', '%' . (preg_replace('/\D/', '', $q) ?: $q) . '%')
                ->orWhereHas('associados', fn ($a) => $a->where('nome', 'like', "%{$q}%")->orWhere(fn ($c) => $c->doCpf($q)))));

        $kanban = $request->input('ver') === 'quadro';

        return view('juridico.casos.index', [
            'casos' => $kanban ? (clone $consulta)->where('etapa', '!=', 'encerrado')->latest('updated_at')->limit(300)->get()->groupBy('etapa')
                : $consulta->latest('updated_at')->paginate(25)->withQueryString(),
            'kanban' => $kanban,
        ]);
    }

    public function create(Request $request)
    {
        abort_unless($this->servico->ehEquipe($request->user()), 403);

        return view('juridico.casos.create', [
            'tipos' => TipoCaso::where('ativo', true)->orderBy('nome')->get(),
            'coletivas' => Caso::where('categoria', 'coletiva')->orderByDesc('id')->get(['id', 'numero', 'titulo', 'numero_processo']),
            'equipe' => User::role(['advogado', 'estagiario'])->orderBy('name')->get(['id', 'name']),
            'associado' => $request->filled('associado') ? Associado::find($request->associado) : null,
            'pai' => $request->filled('pai') ? Caso::find($request->pai) : null,
        ]);
    }

    public function store(Request $request)
    {
        $dados = $request->validate([
            'tipo_id' => ['required', 'exists:jur_tipos_caso,id'],
            'titulo' => ['required', 'string', 'max:250'],
            'caso_pai_id' => ['nullable', 'exists:jur_casos,id'],
            'numero_processo' => ['nullable', 'string', 'max:30'],
            'orgao' => ['nullable', 'string', 'max:200'],
            'classe' => ['nullable', 'string', 'max:150'],
            'instancia' => ['nullable', 'string', 'max:60'],
            'magistrado' => ['nullable', 'string', 'max:150'],
            'ultima_movimentacao' => ['nullable', 'string', 'max:300'],
            'protocolo_aspra' => ['nullable', 'string', 'max:30'],
            'sigiloso' => ['nullable', 'boolean'],
            'resumo' => ['nullable', 'string', 'max:5000'],
            'cpfs' => ['nullable', 'string', 'max:20000'],
            'responsaveis' => ['nullable', 'array'],
            'responsaveis.*' => ['integer', 'exists:users,id'],
        ]);

        // CPFs dos associados (um por linha, vírgula ou espaço)
        $cpfs = collect(preg_split('/[\s,;]+/', (string) ($dados['cpfs'] ?? '')))->map(fn ($c) => preg_replace('/\D/', '', $c))->filter()->unique();
        // Compara só os números (há cadastros antigos com o CPF com pontos e traço)
        $associados = $cpfs->isEmpty() ? collect() : Associado::query()
            ->whereRaw("REPLACE(REPLACE(REPLACE(cpf, '.', ''), '-', ''), ' ', '') IN (" . $cpfs->map(fn () => '?')->join(',') . ')', $cpfs->values()->all())
            ->get(['id', 'cpf'])->mapWithKeys(fn ($a) => [preg_replace('/\D/', '', $a->cpf) => $a->id]);
        $naoAchados = $cpfs->diff($associados->keys());
        if ($naoAchados->isNotEmpty()) {
            return back()->withInput()->with('error', 'CPF não encontrado entre os associados: ' . $naoAchados->join(', ') . '. Confira ou atualize os dados dos associados.');
        }

        $dados['associados'] = $associados->values()->all();
        $dados['responsaveis'] = collect($dados['responsaveis'] ?? [])->mapWithKeys(fn ($id) => [$id => null])->all();

        try {
            $caso = $this->servico->abrir($request->user(), $dados);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('juridico.casos.show', $caso)->with('success', "Caso {$caso->numero} aberto.");
    }

    public function show(Request $request, Caso $caso)
    {
        abort_unless($this->servico->podeVer($request->user(), $caso), 403, 'Você não tem acesso a este caso.');
        $caso->load('tipo', 'associados.contato', 'responsaveis', 'casoPai', 'execucoes', 'triagens.associado', 'associados.situacoes',
            'documentos.assinaturas', 'documentos.autor:id,name', 'andamentos', 'autor:id,name');

        return view('juridico.casos.show', [
            'caso' => $caso,
            'podeAgir' => $this->servico->podeAgir($request->user(), $caso),
            'podeDistribuir' => $request->user()->gestorDoSetorJuridico(),
            'checklist' => $this->servico->checklist($caso),
            'pasta' => $this->servico->pastaProtocolo($caso),
            'modelos' => Modelo::where('ativo', true)->where(fn ($q) => $q->whereNull('tipo_id')->orWhere('tipo_id', $caso->tipo_id))->orderBy('nome')->get(),
            'advogados' => User::role('advogado')->orderBy('name')->get(['id', 'name', 'oab', 'oab_uf']),
            'equipe' => User::role(['advogado', 'estagiario', 'secretaria_juridica'])->orderBy('name')->get(['id', 'name']),
            'linkTriagem' => session('link_triagem'),
        ]);
    }

    public function update(Request $request, Caso $caso)
    {
        $dados = $request->validate([
            'titulo' => ['required', 'string', 'max:250'],
            'numero_processo' => ['nullable', 'string', 'max:30'],
            'orgao' => ['nullable', 'string', 'max:200'],
            'classe' => ['nullable', 'string', 'max:150'],
            'instancia' => ['nullable', 'string', 'max:60'],
            'magistrado' => ['nullable', 'string', 'max:150'],
            'ultima_movimentacao' => ['nullable', 'string', 'max:300'],
            'protocolo_aspra' => ['nullable', 'string', 'max:30'],
            'sigiloso' => ['nullable', 'boolean'],
            'resumo' => ['nullable', 'string', 'max:5000'],
            'responsaveis' => ['nullable', 'array'],
            'responsaveis.*' => ['integer', 'exists:users,id'],
        ]);
        $dados['responsaveis'] = collect($dados['responsaveis'] ?? [])->mapWithKeys(fn ($id) => [$id => null])->all();

        return $this->executar(fn () => $this->servico->atualizar($request->user(), $caso, $dados), 'Dados do caso atualizados.');
    }

    /** Busca no CNJ (DataJud) a classe, a vara/órgão, a instância e as movimentações públicas */
    public function atualizarCnj(Request $request, Caso $caso)
    {
        try {
            app(\App\Services\Juridico\CasoService::class)->exigirAgir($request->user(), $caso);
            $n = app(\App\Services\Juridico\DataJudService::class)->atualizar($caso);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Dados públicos atualizados pelo CNJ ({$n} movimentação(ões) nova(s)).");
    }

    public function etapa(Request $request, Caso $caso)
    {
        $d = $request->validate(['etapa' => ['required', Rule::in(array_keys(Caso::ETAPAS))], 'observacao' => ['nullable', 'string', 'max:2000'], 'visivel_associado' => ['nullable', 'boolean']]);

        return $this->executar(fn () => $this->servico->mudarEtapa($request->user(), $caso, $d['etapa'], $d['observacao'] ?? null, (bool) ($d['visivel_associado'] ?? false)), 'Etapa atualizada.');
    }

    public function encerrar(Request $request, Caso $caso)
    {
        $d = $request->validate(['resultado' => ['required', Rule::in(array_keys(Caso::RESULTADOS))], 'observacao' => ['nullable', 'string', 'max:2000']],
            ['resultado.required' => 'Escolha o resultado do caso.']);

        return $this->executar(fn () => $this->servico->encerrar($request->user(), $caso, $d['resultado'], $d['observacao'] ?? null), 'Caso encerrado.');
    }

    public function reabrir(Request $request, Caso $caso)
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:2000']]);

        return $this->executar(fn () => $this->servico->reabrir($request->user(), $caso, $d['motivo']), 'Caso reaberto.');
    }

    public function nota(Request $request, Caso $caso)
    {
        $d = $request->validate(['texto' => ['required', 'string', 'max:5000'], 'visivel_associado' => ['nullable', 'boolean']]);

        return $this->executar(fn () => $this->servico->nota($request->user(), $caso, $d['texto'], (bool) ($d['visivel_associado'] ?? false)), 'Anotação registrada.');
    }

    public function vincular(Request $request, Caso $caso)
    {
        $d = $request->validate(['cpf' => ['required', 'string'], 'papel' => ['required', Rule::in(array_keys(Caso::PAPEIS_ASSOCIADO))]]);
        $a = Associado::doCpf($d['cpf'])->first();
        if (!$a) {
            return back()->with('error', 'CPF não encontrado entre os associados.');
        }

        return $this->executar(fn () => $this->servico->vincularAssociado($request->user(), $caso, $a, $d['papel']), "{$a->nome} vinculado ao caso.");
    }

    public function desvincular(Request $request, Caso $caso, Associado $associado)
    {
        return $this->executar(fn () => $this->servico->desvincularAssociado($request->user(), $caso, $associado), 'Associado desvinculado.');
    }

    public function triagem(Request $request, Caso $caso)
    {
        $d = $request->validate(['associado_id' => ['required', 'integer'], 'dias' => ['nullable', 'integer', 'min:1', 'max:60']]);
        $a = $caso->associados()->whereKey($d['associado_id'])->firstOrFail();

        try {
            $r = $this->servico->criarTriagem($request->user(), $caso, $a, (int) ($d['dias'] ?? config('juridico.dias_triagem', 15)));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        // O link só aparece agora (no banco fica só o código embaralhado)
        return back()->with('success', 'Link de triagem criado. Copie e envie ao associado.')
            ->with('link_triagem', ['url' => route('juridico.triagem.inicio', $r['token']), 'associado' => $a->nome,
                'celular' => preg_replace('/\D/', '', (string) $a->contato?->tel_celular), 'expira' => $r['triagem']->expira_em->format('d/m/Y')]);
    }

    /** Distribuição do caso pela coordenação */
    public function distribuir(Request $request, Caso $caso)
    {
        abort_unless($this->servico->podeVer($request->user(), $caso), 403, 'Você não tem acesso a este caso.');
        $d = $request->validate(['responsaveis' => ['nullable', 'array'], 'responsaveis.*' => ['integer', 'exists:users,id']]);

        return $this->executar(fn () => $this->servico->distribuir($request->user(), $caso, $d['responsaveis'] ?? []), 'Responsáveis do caso definidos.');
    }

    private function executar(callable $acao, string $sucesso)
    {
        try {
            $acao();
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', $sucesso);
    }
}
