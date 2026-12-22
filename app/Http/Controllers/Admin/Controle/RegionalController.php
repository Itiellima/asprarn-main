<?php

namespace App\Http\Controllers\Admin\Controle;

use App\Http\Controllers\Controller;
use App\Models\Regional;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Cadastro das regionais (Sede e núcleos do interior). Só admin e presidente.
 * Regional com associados ou usuários não é apagada: é desativada.
 */
class RegionalController extends Controller
{
    public function index()
    {
        $regionais = Regional::withCount(['associados', 'usuarios'])
            ->orderByDesc('matriz')
            ->orderBy('nome')
            ->get();

        $semRegional = \App\Models\Associado::withoutGlobalScope('regional')->whereNull('regional_id')->count();

        return view('controle.regionais.index', compact('regionais', 'semRegional'));
    }

    public function store(Request $request)
    {
        Regional::create($this->validar($request));

        return redirect()->route('regionais.index')->with('success', 'Regional cadastrada.');
    }

    public function edit(Regional $regional)
    {
        return view('controle.regionais.edit', compact('regional'));
    }

    public function update(Request $request, Regional $regional)
    {
        $regional->update($this->validar($request, $regional));

        return redirect()->route('regionais.index')->with('success', "Regional {$regional->nome} atualizada.");
    }

    public function destroy(Regional $regional)
    {
        if ($regional->matriz) {
            return back()->with('error', 'A Sede não pode ser apagada.');
        }

        if ($regional->associados()->exists() || $regional->usuarios()->exists()) {
            return back()->with('error', 'Esta regional tem associados ou usuários vinculados: desative-a em vez de apagar.');
        }

        $regional->delete();

        return back()->with('success', 'Regional apagada.');
    }

    private function validar(Request $request, ?Regional $regional = null): array
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:255', Rule::unique('regionais', 'nome')->ignore($regional?->id)],
            'sigla' => ['nullable', 'string', 'max:20'],
            'cidade' => ['nullable', 'string', 'max:255'],
            'data_abertura' => ['nullable', 'date'],
            'telefone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'ativo' => ['nullable', 'boolean'],
        ], [
            'nome.unique' => 'Já existe uma regional com este nome.',
        ]);

        // A Sede continua ativa sempre
        $dados['ativo'] = $regional?->matriz ? true : $request->boolean('ativo');

        return $dados;
    }
}
