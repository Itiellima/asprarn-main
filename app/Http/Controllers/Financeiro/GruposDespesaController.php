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
            'semGrupo' => FinanceiroCategoria::where('tipo', 'despesa')->whereNull('grupo_id')->orderBy('nome')->get(),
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

    private function validar(Request $request, ?FinanceiroGrupoDespesa $grupo = null): array
    {
        $d = $request->validate([
            'nome' => 'required|string|max:100|unique:financeiro_grupos_despesa,nome' . ($grupo ? ',' . $grupo->id : ''),
            'descricao' => 'nullable|string|max:255',
        ], ['nome.unique' => 'Já existe um grupo com este nome.']);

        return $d + ['beneficio_associado' => $request->boolean('beneficio_associado')];
    }
}
