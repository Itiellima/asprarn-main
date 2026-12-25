<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\FinanceiroCategoria;

class CategoriaController extends Controller
{
    public function categoria()
    {

        $categorias = FinanceiroCategoria::with('grupo')->orderBy('tipo')->orderByRaw('codigo IS NULL')->orderBy('codigo')->orderBy('nome')->get();

        return view('financeiro.categoria.index', compact('categorias'));
    }

    public function createCategoria()
    {
        $categoria = new FinanceiroCategoria();

        return view('financeiro.categoria.create', ['categoria' => $categoria, 'grupos' => \App\Models\FinanceiroGrupoDespesa::where('ativo', true)->orderBy('ordem')->get()]);
    }

    public function criarCategoria(Request $request)
    {

        $validated = $request->validate([
            'codigo' => 'nullable|string|max:10',
            'nome' => 'required|string|max:255',
            'tipo' => 'required|in:receita,despesa,transferencia',
            'descricao' => 'nullable|string',
            'grupo_id' => 'nullable|exists:financeiro_grupos_despesa,id',
        ]);
        $validated['grupo_id'] = $validated['tipo'] === 'despesa' ? ($validated['grupo_id'] ?? null) : null;

        FinanceiroCategoria::create($validated);

        return redirect()->route('financeiro.categoria.index')->with('success', 'Categoria criada com sucesso!');
    }

    public function editarCategoria($id)
    {
        $categoria = FinanceiroCategoria::findOrFail($id);

        return view('financeiro.categoria.create', ['categoria' => $categoria, 'grupos' => \App\Models\FinanceiroGrupoDespesa::where('ativo', true)->orderBy('ordem')->get()]);
    }

    public function updateCategoria(Request $request, $id)
    {
        $categoria = FinanceiroCategoria::findOrFail($id);

        $validated = $request->validate([
            'codigo' => 'nullable|string|max:10',
            'nome' => 'required|string|max:255',
            'tipo' => 'required|in:receita,despesa,transferencia',
            'descricao' => 'nullable|string',
            'grupo_id' => 'nullable|exists:financeiro_grupos_despesa,id',
        ]);
        $validated['grupo_id'] = $validated['tipo'] === 'despesa' ? ($validated['grupo_id'] ?? null) : null;

        $categoria->update($validated);

        return redirect()->route('financeiro.categoria.index')->with('success', 'Categoria atualizada com sucesso!');
    }

    public function excluirCategoria($id)
    {
        $categoria = FinanceiroCategoria::findOrFail($id);
        $categoria->delete();

        return redirect()->route('financeiro.categoria.index')->with('success', 'Categoria excluída com sucesso!');
    }
}
