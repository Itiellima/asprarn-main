<?php

namespace App\Http\Controllers\Votacao;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\Diretoria;
use App\Models\Regional;
use App\Models\Votacao\Cedula;
use App\Models\Votacao\Eleitor;
use App\Models\Votacao\Opcao;
use App\Models\Votacao\Pleito;
use App\Services\Votacao\VotacaoService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Gestão das votações: Comissão Eleitoral, presidente e admin (rotas em routes/web/votacao.php) */
class PleitoController extends Controller
{
    /** Fotos das chapas/candidatos: no SeaweedFS, como os outros documentos */
    public const DISCO = 'documentos';

    public const PASTA = 'votacao';

    public function __construct(private VotacaoService $servico)
    {
    }

    public function index()
    {
        return view('votacao.gestao.index', ['pleitos' => Pleito::withCount(['eleitores', 'eleitores as votantes_count' => fn ($q) => $q->whereNotNull('votou_em')])->latest('inicio')->get()]);
    }

    public function create(Request $request)
    {
        $tipo = $request->input('tipo', 'eleicao');
        abort_unless(isset(Pleito::TIPOS[$tipo]), 404);

        return view('votacao.gestao.form', ['p' => null, 'diretorias' => $this->diretorias(), 'tipo' => $tipo]);
    }

    public function store(Request $request)
    {
        $d = $this->validar($request, true);
        try {
            $p = $this->servico->criar($request->user(), $d);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('votacao.gestao.show', $p)->with('success', 'Votação criada. Agora cadastre as chapas/candidatos e monte a folha de votação.');
    }

    public function edit(Pleito $pleito)
    {
        return view('votacao.gestao.form', ['p' => $pleito, 'diretorias' => $this->diretorias(), 'tipo' => $pleito->tipo]);
    }

    public function update(Request $request, Pleito $pleito)
    {
        return $this->executar(fn () => $this->servico->atualizar($request->user(), $pleito, $this->validar($request, false)), 'Votação atualizada.', route('votacao.gestao.show', $pleito));
    }

    public function show(Pleito $pleito)
    {
        $pleito->load('cedulas.opcoes.associado', 'cedulas.regional', 'diretoria');
        $porCedula = $pleito->eleitores()->selectRaw('cedula_id, count(*) as aptos, sum(case when votou_em is not null then 1 else 0 end) as votaram, sum(case when codigo_hash is not null then 1 else 0 end) as com_codigo')
            ->groupBy('cedula_id')->get()->keyBy('cedula_id');
        $manuais = $pleito->eleitores()->whereNotNull('incluido_motivo')->with('associado')->get();

        return view('votacao.gestao.show', ['p' => $pleito, 'porCedula' => $porCedula, 'manuais' => $manuais,
            'regionais' => $pleito->tipo === 'regional' ? Regional::orderByDesc('matriz')->orderBy('nome')->get() : collect(),
            'aptos' => $porCedula->sum('aptos'), 'votaram' => $porCedula->sum('votaram'), 'comCodigo' => $porCedula->sum('com_codigo')]);
    }

    // ------------------------------------------------------------ cédulas e opções

    public function cedula(Request $request, Pleito $pleito, ?Cedula $cedula = null)
    {
        abort_if($cedula && $cedula->pleito_id !== $pleito->id, 404);
        $d = $request->validate(['titulo' => ['required', 'string', 'max:250'], 'regional_id' => ['nullable', 'exists:regionais,id'], 'ordem' => ['nullable', 'integer']]);

        return $this->executar(fn () => $this->servico->salvarCedula($pleito, $d + ['ordem' => $d['ordem'] ?? 0], $cedula), $cedula ? 'Cédula atualizada.' : 'Cédula criada.');
    }

    public function excluirCedula(Cedula $cedula)
    {
        return $this->executar(fn () => $this->servico->excluirCedula($cedula), 'Cédula excluída.');
    }

    public function opcao(Request $request, Cedula $cedula)
    {
        $d = $request->validate([
            'numero' => ['nullable', 'string', 'max:10'],
            'nome' => ['required', 'string', 'max:200'],
            'detalhes' => ['nullable', 'string', 'max:3000'],
            'cpf' => ['nullable', 'string', 'max:20'],
            'ordem' => ['nullable', 'integer'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:4096'],
        ]);
        $dados = ['numero' => $d['numero'] ?? null, 'nome' => $d['nome'], 'detalhes' => $d['detalhes'] ?? null, 'ordem' => $d['ordem'] ?? 0];
        if (!empty($d['cpf'])) {
            $a = Associado::withoutGlobalScope('regional')->doCpf($d['cpf'])->first();
            if (!$a) {
                return back()->withInput()->with('error', 'CPF do candidato/cabeça de chapa não encontrado entre os associados.');
            }
            $dados['associado_id'] = $a->id;
        }
        if (!$cedula->pleito->editavel()) {
            return back()->with('error', 'Depois da zerésima, a votação não pode mais ser alterada.');
        }
        if ($request->hasFile('foto')) {
            $dados['foto'] = $request->file('foto')->store(self::PASTA . "/{$cedula->pleito_id}/fotos", self::DISCO);
        }

        return $this->executar(fn () => $this->servico->salvarOpcao($cedula, $dados), 'Incluído na cédula.');
    }

    public function excluirOpcao(Opcao $opcao)
    {
        $foto = $opcao->foto;
        $r = $this->executar(fn () => $this->servico->excluirOpcao($opcao), 'Excluído da cédula.');
        if ($foto && !Opcao::whereKey($opcao->id)->exists()) {
            Storage::disk(self::DISCO)->delete($foto);
        }

        return $r;
    }

    public function foto(Opcao $opcao)
    {
        abort_unless($opcao->foto && Storage::disk(self::DISCO)->exists($opcao->foto), 404);

        return Storage::disk(self::DISCO)->response($opcao->foto, null, ['Cache-Control' => 'private, max-age=3600']);
    }

    // ------------------------------------------------------------ folha de votação

    public function colegio(Request $request, Pleito $pleito)
    {
        try {
            $r = $this->servico->montarColegio($request->user(), $pleito);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
        $fora = array_filter($r['fora']);

        return back()->with('success', "Folha de votação montada: {$r['incluidos']} eleitores aptos" . ($r['manuais'] ? " ({$r['manuais']} incluídos pela Comissão)" : '') . '.')
            ->with('aviso', $fora ? 'Ficaram de fora: ' . collect($fora)->map(fn ($n, $k) => "{$n} " . VotacaoService::FORA[$k])->join('; ') . '.' : null);
    }

    public function incluirEleitor(Request $request, Pleito $pleito)
    {
        $d = $request->validate(['cpf' => ['required', 'string', 'max:20'], 'motivo' => ['required', 'string', 'min:5', 'max:500']],
            ['motivo.required' => 'Informe o motivo da inclusão (sai na auditoria).']);
        $a = Associado::withoutGlobalScope('regional')->doCpf($d['cpf'])->first();
        if (!$a) {
            return back()->withInput()->with('error', 'CPF não encontrado entre os associados.');
        }

        return $this->executar(fn () => $this->servico->incluirEleitor($request->user(), $pleito, $a, $d['motivo']), "{$a->nome} incluído(a) na folha de votação.");
    }

    public function retirarEleitor(Request $request, Pleito $pleito, Eleitor $eleitor)
    {
        return $this->executar(fn () => $this->servico->retirarEleitor($request->user(), $pleito, $eleitor), 'Retirado(a) da folha de votação.');
    }

    public function codigos(Request $request, Pleito $pleito)
    {
        $d = $request->validate(['cpfs' => ['nullable', 'string', 'max:20000']]);
        $associados = null;
        if (!empty($d['cpfs'])) {
            $cpfs = collect(preg_split('/[\s,;]+/', $d['cpfs']))->map(fn ($c) => preg_replace('/\D/', '', $c))->filter()->values();
            $associados = $cpfs->isEmpty() ? [] : Associado::withoutGlobalScope('regional')
                ->whereRaw("REPLACE(REPLACE(REPLACE(cpf, '.', ''), '-', ''), ' ', '') IN (" . implode(',', array_fill(0, $cpfs->count(), '?')) . ')', $cpfs->all())
                ->pluck('id')->all();
        }
        try {
            $lista = $this->servico->gerarCodigos($request->user(), $pleito, $associados);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
        if ($lista->isEmpty()) {
            return back()->with('aviso', 'Nenhum código novo: todos os eleitores já têm código (para gerar de novo para alguém, informe o CPF).');
        }

        // Os códigos aparecem só nesta página (no banco fica só o resumo)
        return response()->view('votacao.gestao.codigos', ['p' => $pleito, 'lista' => $lista])->header('Cache-Control', 'no-store');
    }

    // ------------------------------------------------------------ fases

    public function zeresima(Request $request, Pleito $pleito)
    {
        return $this->executar(fn () => $this->servico->emitirZeresima($request->user(), $pleito), 'Zerésima emitida. A votação abre sozinha no horário marcado e não pode mais ser alterada.');
    }

    public function encerrar(Request $request, Pleito $pleito)
    {
        return $this->executar(fn () => $this->servico->encerrar($request->user(), $pleito), 'Votação encerrada.');
    }

    public function apurar(Request $request, Pleito $pleito)
    {
        return $this->executar(fn () => $this->servico->apurar($request->user(), $pleito), 'Apuração concluída.', route('votacao.gestao.resultado', $pleito));
    }

    public function cancelar(Request $request, Pleito $pleito)
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:2000']]);

        return $this->executar(fn () => $this->servico->cancelar($request->user(), $pleito, $d['motivo']), 'Votação cancelada.');
    }

    // ------------------------------------------------------------ relatórios (para imprimir / salvar em PDF)

    public function relatorioZeresima(Pleito $pleito)
    {
        abort_unless($pleito->zeresima_em, 404);

        return view('votacao.relatorios.zeresima', ['p' => $pleito->load('cedulas.opcoes', 'cedulas.regional')]);
    }

    public function resultado(Pleito $pleito)
    {
        abort_unless($pleito->apurado_em, 404);

        return view('votacao.relatorios.resultado', ['p' => $pleito, 'nominais' => $this->servico->votosNominais($pleito)]);
    }

    public function votantes(Pleito $pleito)
    {
        abort_unless($pleito->apurado_em, 404);

        return view('votacao.relatorios.votantes', ['p' => $pleito, 'eleitores' => $pleito->eleitores()->with('associado', 'cedula.regional')->get()->sortBy('associado.nome')]);
    }

    // ------------------------------------------------------------ apoio

    private function diretorias()
    {
        return Diretoria::where('status', 'ativo')->orderBy('nome')->get()
            ->each(fn ($d) => $d->membros_ativos = \App\Models\DiretoriaMembro::where('diretoria_id', $d->id)->where('ativo', true)->count());
    }

    private function validar(Request $request, bool $novo): array
    {
        $d = $request->validate([
            'titulo' => ['required', 'string', 'max:250'],
            'tipo' => [$novo ? 'required' : 'nullable', Rule::in(array_keys(Pleito::TIPOS))],
            'descricao' => ['nullable', 'string', 'max:5000'],
            'pergunta' => ['nullable', 'string', 'max:500'],
            'diretoria_id' => ['nullable', 'exists:diretorias,id'],
            'inicio' => ['required', 'date'],
            'fim' => ['required', 'date'],
            'local' => ['nullable', 'string', 'max:100'],
            'comissao_texto' => ['nullable', 'string', 'max:2000'],
            'quite_referencia' => ['nullable', 'date_format:Y-m'],
            'quite_meses' => ['nullable', 'integer', 'min:1', 'max:24'],
        ]);
        $tipo = $novo ? $d['tipo'] : $request->route('pleito')->tipo;
        $porPergunta = in_array($tipo, ['deliberacao', 'consulta'], true);
        $exigeQuite = $tipo !== 'deliberacao' && $request->boolean('exige_quite');
        if ($exigeQuite && empty($d['quite_referencia'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['quite_referencia' => 'Informe até que mês as mensalidades precisam estar pagas.']);
        }
        if ($tipo === 'deliberacao' && empty($d['diretoria_id'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['diretoria_id' => 'Escolha a diretoria ou o conselho que vai deliberar.']);
        }

        $dados = [
            'titulo' => $d['titulo'], 'descricao' => $d['descricao'] ?? null,
            'diretoria_id' => $tipo === 'deliberacao' ? $d['diretoria_id'] : null,
            'inicio' => $d['inicio'], 'fim' => $d['fim'], 'local' => ($d['local'] ?? null) ?: 'Natal',
            'voto_aberto' => $tipo === 'deliberacao' && $request->boolean('voto_aberto'),
            'permite_branco' => $request->boolean('permite_branco'),
            'permite_nulo' => !$porPergunta && $request->boolean('permite_nulo'),
            'exige_quite' => $exigeQuite,
            'quite_referencia' => $exigeQuite ? $d['quite_referencia'] . '-01' : null,
            'quite_meses' => $d['quite_meses'] ?? 3,
            'comissao' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($d['comissao_texto'] ?? ''))))),
        ];
        if ($novo) {
            $dados['tipo'] = $tipo;
            $dados['pergunta'] = $d['pergunta'] ?? null;
        }

        return $dados;
    }

    private function executar(callable $acao, string $sucesso, ?string $destino = null)
    {
        try {
            $acao();
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return ($destino ? redirect($destino) : back())->with('success', $sucesso);
    }
}
