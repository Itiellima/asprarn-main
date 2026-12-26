<?php

namespace App\Http\Controllers\Associado;

use App\Http\Controllers\Controller;
use App\Models\JogoPergunta;
use App\Models\JogoPontuacao;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Espaço de lazer: quiz (adulto e infantil) e jogo da memória, com ranking do mês */
class JogosController extends Controller
{
    public function index(Request $request)
    {
        $mes = now()->format('Y-m');
        $perguntas = fn (string $publico) => JogoPergunta::where('ativo', true)->where('publico', $publico)->inRandomOrder()->limit(8)->get()
            ->map(fn ($p) => ['p' => $p->pergunta, 'o' => $p->opcoes, 'c' => $p->correta, 'e' => $p->explicacao])->values();

        return view('jogos.index', [
            'adulto' => $perguntas('adulto'),
            'infantil' => $perguntas('infantil'),
            'ranking' => JogoPontuacao::with('user:id,name,aparece_ranking')->where('mes', $mes)->selectRaw('user_id, sum(pontos) total')->groupBy('user_id')
                ->orderByDesc('total')->limit(10)->get()->filter(fn ($r) => $r->user?->aparece_ranking),
            'meus' => (int) JogoPontuacao::where('user_id', $request->user()->id)->where('mes', $mes)->sum('pontos'),
        ]);
    }

    public function pontuar(Request $request)
    {
        $d = $request->validate(['jogo' => ['required', Rule::in(['quiz', 'quiz_infantil', 'memoria'])], 'pontos' => ['required', 'integer', 'min:0', 'max:200']]);
        // no máximo 10 partidas pontuadas por dia (para o ranking ser justo)
        if (JogoPontuacao::where('user_id', $request->user()->id)->whereDate('created_at', today())->count() >= 10) {
            return response()->json(['ok' => false, 'mensagem' => 'Você já jogou bastante hoje! Os pontos voltam a contar amanhã.']);
        }
        JogoPontuacao::create(['user_id' => $request->user()->id, 'jogo' => $d['jogo'], 'pontos' => $d['pontos'], 'mes' => now()->format('Y-m')]);

        return response()->json(['ok' => true, 'total' => (int) JogoPontuacao::where('user_id', $request->user()->id)->where('mes', now()->format('Y-m'))->sum('pontos')]);
    }

    public function ranking(Request $request)
    {
        $request->user()->forceFill(['aparece_ranking' => !$request->user()->aparece_ranking])->save();

        return back();
    }

    // ---------- Perguntas (equipe) ----------

    public function perguntas()
    {
        return view('jogos.perguntas', ['perguntas' => JogoPergunta::orderBy('publico')->orderBy('id')->get()]);
    }

    public function salvarPergunta(Request $request, ?JogoPergunta $pergunta = null)
    {
        $d = $request->validate(['publico' => ['required', Rule::in(['adulto', 'infantil'])], 'pergunta' => ['required', 'string', 'max:300'],
            'opcoes' => ['required', 'array', 'min:2', 'max:5'], 'opcoes.*' => ['nullable', 'string', 'max:120'], 'correta' => ['required', 'integer', 'min:0', 'max:4'],
            'explicacao' => ['nullable', 'string', 'max:400'], 'ativo' => ['nullable', 'boolean']]);
        $opcoes = array_values(array_filter(array_map('trim', $d['opcoes']), fn ($o) => $o !== ''));
        if (count($opcoes) < 2 || !isset($opcoes[$d['correta']])) {
            return back()->with('error', 'Preencha ao menos duas respostas e marque a certa.');
        }
        $dados = ['publico' => $d['publico'], 'pergunta' => $d['pergunta'], 'opcoes' => $opcoes, 'correta' => $d['correta'], 'explicacao' => $d['explicacao'] ?? null, 'ativo' => (bool) ($d['ativo'] ?? false)];
        $pergunta?->exists ? $pergunta->update($dados) : JogoPergunta::create($dados);

        return back()->with('success', 'Pergunta salva.');
    }
}
