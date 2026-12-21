<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Services\Financeiro\ImportacaoMensalidadesPlanilhaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/** Importa da planilha financeira antiga só as mensalidades pagas por Pix (quem pagou) */
class ImportarMensalidadesPlanilhaController extends Controller
{
    public function __construct(private ImportacaoMensalidadesPlanilhaService $servico)
    {
    }

    public function index()
    {
        return view('importar-pagamentos.planilha', ['lote' => null]);
    }

    public function ler(Request $request)
    {
        $request->validate(['arquivo' => ['required', 'file', 'max:30720']], ['arquivo.required' => 'Escolha a planilha.']);
        $arquivo = $request->file('arquivo');

        try {
            $resultado = $this->servico->ler($arquivo->getRealPath(), $arquivo->getClientOriginalName());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($resultado['linhas'] === []) {
            return back()->with('error', 'Não encontrei mensalidades pagas por Pix na planilha.');
        }

        // As linhas ficam guardadas por 2 horas; o formulário manda só a decisão de cada linha
        $lote = (string) Str::uuid();
        Cache::put("importacao_planilha:{$request->user()->id}:{$lote}", $resultado['linhas'], now()->addHours(2));

        return view('importar-pagamentos.planilha', [
            'lote' => $lote,
            'linhas' => $resultado['linhas'],
            'ignoradas' => $resultado['ignoradas'],
            'arquivo' => $arquivo->getClientOriginalName(),
        ]);
    }

    public function gravar(Request $request)
    {
        $dados = $request->validate([
            'lote' => ['required', 'string'],
            'associado' => ['nullable', 'array'],
            'associado.*' => ['nullable', 'integer'],
            'cpf' => ['nullable', 'array'],
            'cpf.*' => ['nullable', 'string', 'max:20'],
            'mes' => ['nullable', 'array'],
            'mes.*' => ['nullable', 'date_format:Y-m'],
        ]);

        $chave = "importacao_planilha:{$request->user()->id}:{$dados['lote']}";
        $linhas = Cache::get($chave);
        if (!$linhas) {
            return redirect()->route('importar-planilha.index')->with('error', 'A conferência expirou (2 horas). Envie a planilha de novo.');
        }

        $decisoes = [];
        foreach ($linhas as $i => $linha) {
            $id = (int) ($dados['associado'][$i] ?? 0);
            $cpf = preg_replace('/\D/', '', (string) ($dados['cpf'][$i] ?? ''));
            if (!$id && $cpf !== '') {
                $id = (int) Associado::where('cpf', $cpf)->value('id');
            }
            $decisoes[$i] = ['associado_id' => $id ?: null, 'mes' => $dados['mes'][$i] ?? $linha['mes']];
        }

        $r = $this->servico->gravar($linhas, $decisoes, $request->user());
        Cache::forget($chave);

        return redirect()->route('importar-planilha.index')->with('success',
            "Importação concluída: {$r['criados']} mensalidade(s) registrada(s), {$r['ja_existiam']} já estavam registradas no mês, {$r['puladas']} linha(s) sem associado ficaram de fora.");
    }
}
