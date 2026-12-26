<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\FinanceiroCategoria;
use App\Models\FinanceiroGrupoDespesa;
use Illuminate\Http\Request;

/** Grupos de despesas: a tesouraria nomeia, marca o que é benefício ao associado e diz quais categorias entram em cada um */
class GruposDespesaController extends Controller
{
    public function index()
    {
        return view('financeiro.grupos.index', [
            'grupos' => FinanceiroGrupoDespesa::with(['categorias' => fn ($q) => $q->orderBy('nome')])->orderBy('ordem')->orderBy('nome')->get(),
            // Ordem do plano de contas (2.4, 3.1, 3.2 ... 3.10, 4.1); sem código vai para o fim
            'despesas' => FinanceiroCategoria::where('tipo', 'despesa')->orderBy('nome')->get()
                ->sortBy(fn ($c) => $c->codigo ? '0' . implode('.', array_map(fn ($n) => str_pad($n, 4, '0', STR_PAD_LEFT), explode('.', $c->codigo))) : '1' . $c->nome)->values(),
        ]);
    }

    public function store(Request $request)
    {
        $d = $this->validar($request);
        FinanceiroGrupoDespesa::create($d + ['ordem' => (int) FinanceiroGrupoDespesa::max('ordem') + 10]);

        return back()->with('success', 'Grupo incluído.');
    }

    public function update(Request $request, FinanceiroGrupoDespesa $grupo)
    {
        $d = $this->validar($request, $grupo);
        $grupo->update($d + ['ativo' => $request->boolean('ativo')]);
        // Categorias marcadas para este grupo
        if ($request->has('categorias')) {
            $ids = array_map('intval', (array) $request->input('categorias', []));
            FinanceiroCategoria::where('grupo_id', $grupo->id)->whereNotIn('id', $ids)->update(['grupo_id' => null]);
            FinanceiroCategoria::where('tipo', 'despesa')->whereIn('id', $ids)->update(['grupo_id' => $grupo->id]);
        }

        return back()->with('success', "Grupo \"{$grupo->nome}\" atualizado.");
    }

    /** Salva de uma vez o código, o nome e o grupo de cada despesa */
    public function classificar(Request $request)
    {
        $d = $request->validate([
            'categorias' => 'required|array',
            'categorias.*.codigo' => 'nullable|string|max:10',
            'categorias.*.nome' => 'required|string|max:255',
            'categorias.*.grupo_id' => 'nullable|exists:financeiro_grupos_despesa,id',
        ], ['categorias.*.nome.required' => 'Toda despesa precisa de nome.']);
        $n = 0;
        foreach (FinanceiroCategoria::where('tipo', 'despesa')->whereIn('id', array_keys($d['categorias']))->get() as $cat) {
            $novo = $d['categorias'][$cat->id];
            $cat->fill(['codigo' => $novo['codigo'] ?? null, 'nome' => trim($novo['nome']), 'grupo_id' => $novo['grupo_id'] ?? null]);
            if ($cat->isDirty()) {
                $cat->save();
                $n++;
            }
        }

        return back()->with('success', $n ? "{$n} despesa(s) atualizada(s)." : 'Nenhuma alteração.');
    }

    private function validar(Request $request, ?FinanceiroGrupoDespesa $grupo = null): array
    {
        $d = $request->validate([
            'nome' => 'required|string|max:100|unique:financeiro_grupos_despesa,nome' . ($grupo ? ',' . $grupo->id : ''),
            'descricao' => 'nullable|string|max:255',
        ], ['nome.unique' => 'Já existe um grupo com este nome.']);

        return $d + ['beneficio_associado' => $request->boolean('beneficio_associado')];
    }
}
