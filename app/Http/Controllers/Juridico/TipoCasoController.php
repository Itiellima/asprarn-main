<?php

namespace App\Http\Controllers\Juridico;

use App\Http\Controllers\Controller;
use App\Models\Juridico\TipoCaso;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Tipos de caso: perguntas da triagem e documentos exigidos (presidente e admin) */
class TipoCasoController extends Controller
{
    public function index()
    {
        return view('juridico.tipos', ['tipos' => TipoCaso::orderBy('categoria')->orderBy('nome')->get()]);
    }

    public function store(Request $request)
    {
        TipoCaso::create($this->dados($request));

        return back()->with('success', 'Tipo de caso criado.');
    }

    public function update(Request $request, TipoCaso $tipo)
    {
        $tipo->update($this->dados($request));

        return back()->with('success', "Tipo \"{$tipo->nome}\" atualizado. Os links de triagem já enviados continuam com as perguntas antigas.");
    }

    /**
     * As perguntas chegam como texto, uma por linha:
     *   texto da pergunta | tipo (texto, sim_nao, data, opcoes) | obrigatória (sim/não) | opção 1; opção 2
     */
    private function dados(Request $request): array
    {
        $d = $request->validate([
            'nome' => ['required', 'string', 'max:150'],
            'categoria' => ['required', Rule::in(array_keys(TipoCaso::CATEGORIAS))],
            'perguntas_texto' => ['nullable', 'string', 'max:10000'],
            'documentos_texto' => ['nullable', 'string', 'max:5000'],
            'ativo' => ['nullable', 'boolean'],
        ]);

        $perguntas = [];
        foreach (preg_split('/\R/', (string) ($d['perguntas_texto'] ?? '')) as $linha) {
            $p = array_map('trim', explode('|', $linha));
            if (($p[0] ?? '') === '') {
                continue;
            }
            $tipo = array_key_exists($p[1] ?? '', TipoCaso::TIPOS_PERGUNTA) ? $p[1] : 'texto';
            $item = ['texto' => $p[0], 'tipo' => $tipo, 'obrigatoria' => in_array(mb_strtolower($p[2] ?? ''), ['sim', 's', '1', 'obrigatória', 'obrigatoria'], true)];
            if ($tipo === 'opcoes') {
                $item['opcoes'] = array_values(array_filter(array_map('trim', explode(';', $p[3] ?? ''))));
                if (!$item['opcoes']) {
                    abort(back()->withInput()->with('error', "A pergunta \"{$p[0]}\" é de opções, mas não tem opções (separe com ponto e vírgula)."));
                }
            }
            $perguntas[] = $item;
        }

        return [
            'nome' => $d['nome'],
            'categoria' => $d['categoria'],
            'perguntas' => $perguntas,
            'documentos_exigidos' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($d['documentos_texto'] ?? ''))))),
            'ativo' => $request->boolean('ativo'),
        ];
    }
}
