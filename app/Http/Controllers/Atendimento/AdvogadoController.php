<?php

namespace App\Http\Controllers\Atendimento;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdvogadoRequest;
use App\Models\Advogado;

/** Cadastro de advogados (admin e moderador, ver routes/web/admin.php) */
class AdvogadoController extends Controller
{
    public function index()
    {
        $advogados = Advogado::withCount('atendimentos')->orderByDesc('ativo')->orderBy('nome')->get();

        return view('atendimentos.advogados.index', compact('advogados'));
    }

    public function store(AdvogadoRequest $request)
    {
        Advogado::create($request->only(AdvogadoRequest::CAMPOS));

        return back()->with('success', 'Advogado cadastrado.');
    }

    public function edit(Advogado $advogado)
    {
        return view('atendimentos.advogados.edit', compact('advogado'));
    }

    public function update(AdvogadoRequest $request, Advogado $advogado)
    {
        $advogado->update($request->only(AdvogadoRequest::CAMPOS));

        return redirect()->route('advogados.index')->with('success', 'Advogado atualizado.');
    }

    public function destroy(Advogado $advogado)
    {
        // Quem já atendeu fica no histórico: desativa em vez de excluir
        if ($advogado->atendimentos()->exists()) {
            return back()->with('error', 'Este advogado tem atendimentos registrados. Desative-o em vez de excluir.');
        }

        $advogado->delete();

        return back()->with('success', 'Advogado excluído.');
    }
}
