<?php

namespace App\Http\Controllers\Admin\Gestao;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\Automacao;
use App\Models\Situacao;
use App\Services\AutomacaoService;
use Illuminate\Http\Request;

/**
 * Automações de mensagens.
 * - executar/test: chamados pelo n8n (routes/api.php, header x-api-key). As regras ficam no AutomacaoService.
 * - index/create/destroy: tela da diretoria.
 */
class AutomacaoController extends Controller
{
    public function __construct(private AutomacaoService $servico)
    {
    }

    /** Envio real: devolve os destinatários de hoje e grava a execução */
    public function executar()
    {
        $resultados = $this->servico->paraHoje()->map(function (array $item) {
            $this->servico->marcarExecutada($item['automacao']);

            // Formato usado pelo n8n: não renomear as chaves
            return [
                'automacao' => $item['automacao']->nome,
                'mensagens' => $item['automacao']->mensagem,
                'associados' => $item['associados']->pluck('nome'),
                'telefones' => $item['associados']->map(fn ($associado) => $this->servico->telefone($associado)),
            ];
        });

        return response()->json(['status' => 'ok', 'resultados' => $resultados]);
    }

    /** Simulação: mesmas regras do envio real, sem gravar a execução (não bloqueia o envio do dia) */
    public function test()
    {
        $resultados = $this->servico->paraHoje()->map(fn (array $item) => [
            'automacao' => $item['automacao']->nome,
            'mensagem' => $item['automacao']->mensagem,
            'associados' => $item['associados']->pluck('nome'),
            'telefones' => $item['associados']->map(fn ($associado) => $this->servico->telefone($associado)),
        ]);

        return response()->json(['status' => 'ok', 'resultados' => $resultados]);
    }

    public function index()
    {
        $automacoes = Automacao::all();
        $associados = Associado::all();
        $situacoes = Situacao::all();

        return view('automacoes.index', compact('automacoes', 'associados', 'situacoes'));
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'nome' => 'required|string|max:255',
            'mensagem' => 'required|string',
            'data_inicio' => 'required|date',
            'repetir_dias' => 'nullable|integer|min:1|max:31',
            'intervalo_dias' => 'nullable|integer|min:0',
            'situacao_id' => 'required|exists:situacoes,id',
            'ativo' => 'required|boolean',
            'tipo_execucao' => 'nullable|string',
        ]);

        $data['ativo'] = $request->has('ativo');

        Automacao::create($data);

        return redirect()->route('automacoes.index')->with('success', 'Automação criada com sucesso.');
    }

    public function destroy($id)
    {
        $automacao = Automacao::findOrFail($id);
        $automacao->delete();

        return redirect()->route('automacoes.index')->with('success', 'Automação deletada com sucesso.');
    }
}
