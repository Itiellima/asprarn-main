<?php

namespace App\Http\Controllers\Eleicao;

use App\Exceptions\EleicaoException;
use App\Http\Controllers\Controller;
use App\Http\Requests\EleicaoCandidatoRequest;
use App\Http\Requests\EleicaoRequest;
use App\Models\Eleicao;
use App\Models\EleicaoCandidato;
use App\Models\Situacao;
use App\Services\EleicaoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Gestão das eleições pela diretoria (somente admin, ver routes/web/diretoria.php).
 * Nenhuma tela daqui mostra voto individual: durante a votação só a participação,
 * depois da apuração só os totais.
 */
class EleicaoController extends Controller
{
    public function __construct(private EleicaoService $servico)
    {
    }

    public function index()
    {
        $eleicoes = Eleicao::withCount('candidatos')->latest()->get();

        return view('eleicoes.index', compact('eleicoes'));
    }

    public function create()
    {
        $situacoes = Situacao::orderBy('nome')->get();

        return view('eleicoes.create', compact('situacoes'));
    }

    public function store(EleicaoRequest $request)
    {
        $eleicao = DB::transaction(function () use ($request) {
            $eleicao = new Eleicao($request->only(EleicaoRequest::CAMPOS));
            $eleicao->criada_por = $request->user()->id;
            $eleicao->save();
            $eleicao->situacoes()->sync($request->input('situacoes'));

            $this->servico->registrar($eleicao, $request->user(), 'criacao', 'Eleição criada em rascunho.');

            return $eleicao;
        });

        return redirect()->route('eleicoes.show', $eleicao)
            ->with('success', 'Eleição criada. Agora cadastre os candidatos.');
    }

    public function show(Eleicao $eleicao)
    {
        $eleicao->load(['situacoes', 'candidatos.foto', 'registros.usuario', 'criador', 'canceladaPor']);

        $dados = ['eleicao' => $eleicao, 'integra' => null];

        if ($eleicao->emRascunho()) {
            $dados['situacoes'] = Situacao::orderBy('nome')->get();
            $dados['eleitoresPrevistos'] = $this->servico->eleitoresPrevistos($eleicao)->count();
            $dados['semLogin'] = $this->servico->eleitoresSemLogin($eleicao)->orderBy('nome')->get(['id', 'nome', 'matricula']);
        } else {
            $dados['totalEleitores'] = $eleicao->eleitores()->count();
            $dados['totalVotantes'] = $eleicao->eleitores()->whereNotNull('votou_em')->count();
        }

        if ($eleicao->temResultado()) {
            $dados['integra'] = $this->servico->integra($eleicao);
        }

        return view('eleicoes.show', $dados);
    }

    public function update(EleicaoRequest $request, Eleicao $eleicao)
    {
        if (!$eleicao->emRascunho()) {
            return back()->with('error', 'Depois de aberta, a eleição não pode ser alterada.');
        }

        DB::transaction(function () use ($request, $eleicao) {
            $eleicao->fill($request->only(EleicaoRequest::CAMPOS));
            $alterados = array_keys($eleicao->getDirty());
            $eleicao->save();

            $mudancaSituacoes = $eleicao->situacoes()->sync($request->input('situacoes'));
            if (array_filter($mudancaSituacoes)) {
                $alterados[] = 'situacoes';
            }

            if ($alterados) {
                $this->servico->registrar($eleicao, $request->user(), 'edicao', 'Campos alterados: ' . implode(', ', $alterados) . '.');
            }
        });

        return back()->with('success', 'Eleição atualizada.');
    }

    public function destroy(Eleicao $eleicao)
    {
        if (!$eleicao->emRascunho()) {
            return back()->with('error', 'Só é possível excluir eleição em rascunho.');
        }

        DB::transaction(function () use ($eleicao) {
            // Um a um, para cada candidato apagar a própria foto do bucket
            $eleicao->candidatos()->get()->each->delete();
            $eleicao->delete();
        });

        return redirect()->route('eleicoes.index')->with('success', 'Eleição excluída.');
    }

    public function candidatoStore(EleicaoCandidatoRequest $request, Eleicao $eleicao)
    {
        if (!$eleicao->emRascunho()) {
            return back()->with('error', 'Depois de aberta, os candidatos não podem ser alterados.');
        }

        $caminho = $request->file('foto')?->store('eleicoes', 'midia');

        try {
            DB::transaction(function () use ($request, $eleicao, $caminho) {
                $candidato = $eleicao->candidatos()->create($request->only('nome'));

                if ($caminho) {
                    $candidato->foto()->create([
                        'path' => $caminho,
                        'tipo_documento' => 'imagem',
                        'status' => 'ativo',
                        'observacao' => 'Foto de candidato',
                    ]);
                }

                $this->servico->registrar($eleicao, $request->user(), 'candidato_incluido', "Candidato incluído: {$candidato->nome}.");
            });
        } catch (\Throwable $e) {
            // Não deixa a foto sem dono no bucket
            if ($caminho) {
                Storage::disk('midia')->delete($caminho);
            }
            report($e);

            return back()->with('error', 'Não foi possível cadastrar o candidato.');
        }

        return back()->with('success', 'Candidato cadastrado.');
    }

    public function candidatoDestroy(Request $request, Eleicao $eleicao, EleicaoCandidato $candidato)
    {
        if ($candidato->eleicao_id !== $eleicao->id) {
            abort(404);
        }
        if (!$eleicao->emRascunho()) {
            return back()->with('error', 'Depois de aberta, os candidatos não podem ser alterados.');
        }

        DB::transaction(function () use ($request, $eleicao, $candidato) {
            $candidato->delete();
            $this->servico->registrar($eleicao, $request->user(), 'candidato_removido', "Candidato removido: {$candidato->nome}.");
        });

        return back()->with('success', 'Candidato removido.');
    }

    public function abrir(Request $request, Eleicao $eleicao)
    {
        try {
            $this->servico->abrir($eleicao, $request->user());
        } catch (EleicaoException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Eleição aberta. A lista de eleitores foi congelada.');
    }

    public function apurar(Request $request, Eleicao $eleicao)
    {
        try {
            $this->servico->apurar($eleicao, $request->user());
        } catch (EleicaoException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Apuração concluída.');
    }

    /** Cancelamento (ou anulação, se já apurada): motivo obrigatório e senha do admin */
    public function cancelar(Request $request, Eleicao $eleicao)
    {
        $dados = $request->validate([
            'motivo' => ['required', 'string', 'min:10', 'max:1000'],
            'password' => ['required', 'string'],
        ], [
            'motivo.required' => 'Informe o motivo do cancelamento.',
            'motivo.min' => 'Descreva o motivo com pelo menos 10 caracteres.',
            'motivo.max' => 'O motivo pode ter no máximo 1000 caracteres.',
            'password.required' => 'Digite sua senha para confirmar o cancelamento.',
        ]);

        if (!Hash::check($dados['password'], $request->user()->password)) {
            return back()->withErrors(['password' => 'Senha incorreta.'])->withInput($request->only('motivo'));
        }

        try {
            $this->servico->cancelar($eleicao, $request->user(), trim($dados['motivo']));
        } catch (EleicaoException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Eleição cancelada. Nenhum dado foi apagado.');
    }

    /** Ata para imprimir ou salvar em PDF pelo navegador (também a de cancelamento) */
    public function ata(Eleicao $eleicao)
    {
        if (!$eleicao->apurada() && !$eleicao->cancelada()) {
            return redirect()->route('eleicoes.show', $eleicao)->with('error', 'A ata só fica disponível depois da apuração.');
        }

        $eleicao->load(['situacoes', 'registros.usuario', 'canceladaPor']);
        $votantes = $eleicao->eleitores()->whereNotNull('votou_em')->get(['nome']);
        $totalEleitores = $eleicao->eleitores()->count();
        $integra = $eleicao->temResultado() ? $this->servico->integra($eleicao) : true;

        return view('eleicoes.ata', compact('eleicao', 'votantes', 'totalEleitores', 'integra'));
    }
}
