<?php

namespace App\Http\Controllers\Financeiro;

use App\Helpers\CpfHelper;
use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\Plano;
use Illuminate\Http\Request;

/**
 * Financeiro → Planos → "Planos dos associados": o Financeiro acha o associado e vincula o plano,
 * sem abrir o resto do cadastro. Quem é de uma regional só vê os associados dela (RegionalScope).
 */
class PlanosAssociadosController extends Controller
{
    public function index(Request $request)
    {
        $busca = trim((string) $request->query('busca'));
        $numeros = preg_replace('/\D/', '', $busca);

        $associados = Associado::query()
            ->when($busca !== '', fn ($q) => $q->where(fn ($q) => $q->where('nome', 'like', "%{$busca}%")
                ->orWhere('matricula', 'like', "%{$busca}%")
                ->when(strlen($numeros) === 11, fn ($q) => $q->orWhereIn('cpf', [$numeros, CpfHelper::formatar($numeros)]))))
            ->orderBy('nome')->paginate(20)->withQueryString();

        $planos = Plano::vinculosEmVigor()->join('planos', 'planos.id', '=', 'associado_plano.plano_id')
            ->whereIn('associado_plano.associado_id', $associados->pluck('id'))
            ->orderBy('associado_plano.data_inicio')->pluck('planos.nome', 'associado_plano.associado_id');

        return view('planos.associados', compact('associados', 'planos', 'busca'));
    }

    public function show(int $id)
    {
        $associado = Associado::findOrFail($id);

        return view('planos.associado', compact('associado'));
    }
}
