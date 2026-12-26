<?php

namespace App\Http\Controllers\Juridico;

use App\Http\Controllers\Controller;
use App\Models\Juridico\Caso;
use App\Models\Juridico\Triagem;
use App\Services\Juridico\CasoService;
use Illuminate\Http\Request;

class PainelController extends Controller
{
    public function __invoke(Request $request, CasoService $servico)
    {
        $user = $request->user();
        abort_unless($servico->ehEquipe($user), 403, 'Seu usuário não tem perfil no Jurídico.');

        $visiveis = $servico->visiveis($user);
        $abertos = (clone $visiveis)->where('etapa', '!=', 'encerrado');

        return view('juridico.painel', [
            'porEtapa' => (clone $visiveis)->selectRaw('etapa, count(*) as total')->groupBy('etapa')->pluck('total', 'etapa'),
            'porCategoria' => (clone $abertos)->selectRaw('categoria, count(*) as total')->groupBy('categoria')->pluck('total', 'categoria'),
            'totalAbertos' => (clone $abertos)->count(),
            'meus' => (clone $abertos)->whereHas('responsaveis', fn ($q) => $q->whereKey($user->id))->with('tipo', 'associados:id,nome')->latest('updated_at')->limit(10)->get(),
            'triagensRespondidas' => Triagem::with('caso:id,numero,titulo', 'associado:id,nome')
                ->where('status', 'respondida')->whereHas('caso', fn ($q) => $q->where('etapa', 'triagem')->whereIn('id', (clone $visiveis)->select('id')))
                ->latest('respondida_em')->limit(10)->get(),
            'semResponsavel' => $user->gestorDoSetorJuridico()
                ? (clone $abertos)->whereDoesntHave('responsaveis')->with('tipo')->latest()->limit(15)->get() : collect(),
            'coordenacao' => $user->gestorDoSetorJuridico(),
            'pecasAguardando' => \App\Models\Juridico\Documento::with('caso:id,numero,titulo')->where('status', 'rascunho')
                ->whereIn('caso_id', (clone $abertos)->select('id'))->latest()->limit(10)->get(),
        ]);
    }
}
