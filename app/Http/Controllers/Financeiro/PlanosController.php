<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlanoRequest;
use App\Models\Plano;
use Illuminate\Support\Facades\DB;

class PlanosController extends Controller
{
    public function index()
    {
        $planos = Plano::all();
        $vinculados = DB::table('associado_plano')->selectRaw('plano_id, count(distinct associado_id) as total')->groupBy('plano_id')->pluck('total', 'plano_id');

        return view('planos.index', compact('planos', 'vinculados'));
    }

    public function create()
    {
        $plano = new Plano();

        return view('planos.create', compact('plano'));
    }

    public function store(PlanoRequest $request)
    {
        try {
            Plano::create($request->only(PlanoRequest::CAMPOS));
        } catch (\Exception $e) {
            report($e); // detalhe técnico vai para o log, não para a tela
            return redirect()->back()->withInput()->with('error', 'Erro ao criar o plano. Tente novamente.');
        }

        return redirect()->route('planos.index')->with('success', 'Plano criado com sucesso!');
    }

    public function edit($id)
    {
        $plano = Plano::findOrFail($id);

        return view('planos.create', compact('plano'));
    }

    public function update(PlanoRequest $request, $id)
    {
        $plano = Plano::findOrFail($id);

        try {
            $plano->update($request->only(PlanoRequest::CAMPOS));
        } catch (\Exception $e) {
            report($e);
            return redirect()->back()->withInput()->with('error', 'Erro ao atualizar o plano. Tente novamente.');
        }

        return redirect()->route('planos.index')->with('success', 'Plano atualizado com sucesso!');
    }

    public function destroy($id)
    {
        $plano = Plano::findOrFail($id);

        // Excluir o plano apagaria junto os vínculos dos associados, inclusive o histórico
        $total = DB::table('associado_plano')->where('plano_id', $plano->id)->distinct()->count('associado_id');
        if ($total > 0) {
            return redirect()->route('planos.index')->with('error', "O plano {$plano->nome} não pode ser excluído: "
                . ($total === 1 ? 'há 1 associado vinculado' : "há {$total} associados vinculados")
                . ' (contando os planos já encerrados). Para mudar o valor ou os benefícios, use "Editar plano".');
        }

        $plano->delete();

        return redirect()->route('planos.index')->with('success', 'Plano excluído com sucesso!');
    }
}
