<?php

namespace App\Http\Controllers\Votacao;

use App\Http\Controllers\Controller;
use App\Models\Votacao\Eleitor;
use App\Models\Votacao\Opcao;
use App\Models\Votacao\Pleito;
use App\Services\Votacao\VotacaoService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

/**
 * Caminho do eleitor, como em 2018: Votação → escolher → confirmar → "Seu voto foi computado".
 * O associado logado vota pela área do associado; quem não tem acesso entra com CPF + código.
 */
class EleitorController extends Controller
{
    public function __construct(private VotacaoService $servico)
    {
    }

    public function login(Request $request)
    {
        if ($request->user()?->associado_id) {
            return redirect()->route('votacao.lista');
        }

        return view('votacao.eleitor.login', ['logado' => (bool) $request->session()->get('votante')]);
    }

    public function entrar(Request $request)
    {
        $d = $request->validate(['cpf' => ['required', 'string', 'max:20'], 'codigo' => ['required', 'string', 'max:20']],
            ['cpf.required' => 'Informe o CPF.', 'codigo.required' => 'Informe o código de acesso.']);

        $chave = 'votar:' . preg_replace('/\D/', '', $d['cpf']) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($chave, 5)) {
            return back()->withInput($request->only('cpf'))->with('error', 'Muitas tentativas. Aguarde ' . ceil(RateLimiter::availableIn($chave) / 60) . ' minuto(s).');
        }

        $e = $this->servico->entrar($d['cpf'], $d['codigo']);
        if (!$e) {
            RateLimiter::hit($chave, 900);

            return back()->withInput($request->only('cpf'))->with('error', 'CPF ou código de acesso não confere.');
        }
        RateLimiter::clear($chave);

        // Pode haver mais de uma votação (um código para cada): acumula na mesma sessão
        $v = $request->session()->get('votante');
        if ($v && $v['associado_id'] !== $e->associado_id) {
            $v = null;
        }
        $request->session()->regenerate();
        $request->session()->put('votante', [
            'associado_id' => $e->associado_id,
            'nome' => $e->associado->nome,
            'eleitores' => array_values(array_unique(array_merge($v['eleitores'] ?? [], [$e->id]))),
            'ultimo' => now()->timestamp,
        ]);

        return redirect()->route('votacao.lista');
    }

    public function sair(Request $request)
    {
        $request->session()->forget('votante');
        $request->session()->regenerateToken();

        return redirect()->route('votacao.entrar')->with('success', 'Você saiu do sistema de votação.');
    }

    public function lista(Request $request)
    {
        return view('votacao.eleitor.lista', ['eleitores' => $this->meus($request)->sortByDesc(fn ($e) => $e->pleito->inicio)->values()]);
    }

    public function cedula(Request $request, Pleito $pleito)
    {
        $e = $this->meu($request, $pleito);
        if ($e->votou_em) {
            return redirect()->route('votacao.lista')->with('aviso', 'Seu voto nesta votação já foi registrado.');
        }
        if ($pleito->situacao() !== 'aberta') {
            return redirect()->route('votacao.lista')->with('error', 'Esta votação não está aberta.');
        }

        return view('votacao.eleitor.cedula', ['p' => $pleito, 'e' => $e, 'cedula' => $e->cedula->load('opcoes.associado')]);
    }

    public function confirmar(Request $request, Pleito $pleito)
    {
        $e = $this->meu($request, $pleito);
        $escolha = (string) $request->input('escolha');
        $opcao = ctype_digit($escolha) ? Opcao::with('associado')->where('cedula_id', $e->cedula_id)->find((int) $escolha) : null;
        abort_unless($opcao || in_array($escolha, ['branco', 'nulo'], true), 422);

        return view('votacao.eleitor.confirmar', ['p' => $pleito, 'e' => $e, 'escolha' => $escolha, 'opcao' => $opcao]);
    }

    public function votar(Request $request, Pleito $pleito)
    {
        $e = $this->meu($request, $pleito);
        $escolha = (string) $request->input('escolha');
        try {
            $comprovante = $this->servico->votar($e, ctype_digit($escolha) ? (int) $escolha : $escolha);
        } catch (DomainException $ex) {
            return redirect()->route('votacao.lista')->with('error', $ex->getMessage());
        }

        return redirect()->route('votacao.comprovante', $pleito)->with('comprovante', $comprovante)->with('success', 'Voto incluído com sucesso.');
    }

    public function comprovante(Request $request, Pleito $pleito)
    {
        $e = $this->meu($request, $pleito);
        abort_unless($e->votou_em, 404);

        return view('votacao.eleitor.comprovante', ['p' => $pleito, 'e' => $e]);
    }

    public function resultado(Request $request, Pleito $pleito)
    {
        $this->meu($request, $pleito);
        abort_unless($pleito->apurado_em, 404);

        return view('votacao.relatorios.resultado', ['p' => $pleito, 'nominais' => collect(), 'paraEleitor' => true]);
    }

    public function foto(Request $request, Opcao $opcao)
    {
        abort_unless($this->meus($request)->contains('cedula_id', $opcao->cedula_id), 403);
        abort_unless($opcao->foto && Storage::disk(PleitoController::DISCO)->exists($opcao->foto), 404);

        return Storage::disk(PleitoController::DISCO)->response($opcao->foto, null, ['Cache-Control' => 'private, max-age=3600']);
    }

    /** As linhas da folha de votação do eleitor: pela conta (associado logado) ou pelos códigos usados nesta sessão */
    private function meus(Request $request): Collection
    {
        $q = Eleitor::with('pleito', 'cedula.regional')->whereHas('pleito', fn ($q) => $q->whereNull('cancelado_em')->whereNotNull('zeresima_em'));
        $associado = $request->user()?->associado_id;

        return $associado
            ? $q->where('associado_id', $associado)->get()
            : $q->whereIn('id', $request->session()->get('votante.eleitores', []))->get();
    }

    private function meu(Request $request, Pleito $pleito): Eleitor
    {
        $e = $this->meus($request)->firstWhere('pleito_id', $pleito->id);
        abort_unless($e, 403, 'Você não está na folha de votação desta votação.');

        return $e;
    }
}
