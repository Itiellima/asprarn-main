<?php

namespace App\Http\Controllers\Juridico;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Services\AuditoriaService;
use App\Services\Juridico\CasoService;
use Illuminate\Http\Request;

/** Consulta aos dados dos associados: só leitura (a equipe jurídica não altera o cadastro; cada consulta fica na auditoria) */
class AssociadoController extends Controller
{
    public function index(Request $request, CasoService $servico)
    {
        abort_unless($servico->ehEquipe($request->user()), 403);
        $q = trim((string) $request->q);

        return view('juridico.associados.index', [
            'associados' => $q === '' ? collect() : Associado::with('contato', 'situacoes')
                ->where(fn ($c) => $c->where('nome', 'like', "%{$q}%")->orWhere(fn ($c) => $c->doCpf($q))
                    ->orWhere('matricula', $q)->orWhere('nome_guerra', 'like', "%{$q}%"))
                ->orderBy('nome')->limit(50)->get(),
            'total' => Associado::whereNull('desfiliado_em')->count(),
        ]);
    }

    public function show(Request $request, Associado $associado, CasoService $servico, AuditoriaService $auditoria)
    {
        abort_unless($servico->ehEquipe($request->user()), 403);
        $auditoria->registrar('acessou_dados', ['recurso_tipo' => 'Associado', 'recurso_id' => $associado->id, 'recurso_descricao' => $associado->descricaoAuditoria()], $request->user());

        return view('juridico.associados.show', [
            'a' => $associado->load('endereco', 'contato', 'situacoes'),
            'casos' => $servico->visiveis($request->user())->whereHas('associados', fn ($q) => $q->whereKey($associado->id))->with('tipo')->latest()->get(),
        ]);
    }
}
