<?php

namespace App\Http\Controllers\Associado;

use App\Exceptions\EleicaoException;
use App\Http\Controllers\Controller;
use App\Models\Eleicao;
use App\Models\EleicaoEleitor;
use App\Services\EleicaoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Voto do associado. Só entra quem está na lista de eleitores congelada na abertura.
 * O associado vem sempre do usuário logado; não há id de associado na URL para trocar.
 */
class VotoController extends Controller
{
    public function __construct(private EleicaoService $servico)
    {
    }

    /** Cédula, comprovante (se já votou) ou resultado (se apurada) */
    public function show(Request $request, Eleicao $eleicao)
    {
        $eleitor = $this->eleitor($request, $eleicao);
        $eleicao->load('candidatos.foto');

        // Ordem sorteada a cada visita: nenhum candidato fica sempre em primeiro
        $candidatos = $eleicao->candidatos->shuffle();

        return view('votacao.show', compact('eleicao', 'eleitor', 'candidatos'));
    }

    /** Resumo do voto antes de gravar, com a senha */
    public function confirmar(Request $request, Eleicao $eleicao)
    {
        $eleitor = $this->eleitor($request, $eleicao);

        if ($eleitor->votou_em || !$eleicao->recebendoVotos()) {
            return redirect()->route('votacao.show', $eleicao);
        }

        $candidato = $eleicao->candidatos()->with('foto')->find($request->query('candidato'));

        if (!$candidato) {
            return redirect()->route('votacao.show', $eleicao)->with('error', 'Escolha um candidato.');
        }

        return view('votacao.confirmar', compact('eleicao', 'candidato'));
    }

    public function votar(Request $request, Eleicao $eleicao)
    {
        $this->eleitor($request, $eleicao);

        $dados = $request->validate([
            'candidato_id' => ['required', 'integer'],
            'password' => ['required', 'string'],
        ], [
            'password.required' => 'Digite sua senha para confirmar o voto.',
        ]);

        // Confirma que é o próprio associado votando, mesmo com a sessão aberta num aparelho
        if (!Hash::check($dados['password'], $request->user()->password)) {
            return redirect()
                ->route('votacao.confirmar', [$eleicao, 'candidato' => $dados['candidato_id']])
                ->withErrors(['password' => 'Senha incorreta.']);
        }

        try {
            $this->servico->votar($eleicao, $request->user()->associado_id, (int) $dados['candidato_id']);
        } catch (EleicaoException $e) {
            return redirect()->route('votacao.show', $eleicao)->with('error', $e->getMessage());
        }

        return redirect()->route('votacao.show', $eleicao)->with('success', 'Voto registrado. Obrigado por votar!');
    }

    /** Linha do associado logado na lista de eleitores; quem não está na lista recebe 404 */
    private function eleitor(Request $request, Eleicao $eleicao): EleicaoEleitor
    {
        $associadoId = $request->user()->associado_id;

        abort_unless($associadoId, 404);

        return EleicaoEleitor::where('eleicao_id', $eleicao->id)
            ->where('associado_id', $associadoId)
            ->firstOr(fn () => abort(404));
    }
}
