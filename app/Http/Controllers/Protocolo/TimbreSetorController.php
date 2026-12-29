<?php

namespace App\Http\Controllers\Protocolo;

use App\Http\Controllers\Controller;
use App\Models\ProtocoloUnidade;
use App\Services\AuditoriaService;
use Illuminate\Http\Request;

/** Timbre dos documentos de cada setor: quem é do setor (e as Presidências/Admin) edita o nome e os contatos */
class TimbreSetorController extends Controller
{
    private function podeEditar(Request $r, ProtocoloUnidade $unidade): bool
    {
        $u = $r->user();

        return $u->hasAnyRole(['presidente', 'presidente_deliberativo', 'admin']) || $u->unidadesProtocolo()->whereKey($unidade->id)->exists();
    }

    public function edit(Request $r, ProtocoloUnidade $unidade)
    {
        abort_unless($this->podeEditar($r, $unidade), 403);

        return view('protocolo.timbre-setor', ['unidade' => $unidade, 't' => $unidade->timbre(), 'padrao' => ProtocoloUnidade::TIMBRE_PADRAO]);
    }

    public function update(Request $r, ProtocoloUnidade $unidade, AuditoriaService $auditoria)
    {
        abort_unless($this->podeEditar($r, $unidade), 403);
        $d = $r->validate([
            'timbre_brasao' => 'required|in:geral,juridico',
            'timbre_departamento' => 'nullable|string|max:120',
            'timbre_mostrar_departamento' => 'nullable|boolean',
            'timbre_emails' => ['nullable', 'string', 'max:300', function ($a, $v, $falha) {
                foreach (array_filter(array_map('trim', preg_split('/[,;\n]+/', (string) $v))) as $e) {
                    if (!filter_var($e, FILTER_VALIDATE_EMAIL)) {
                        $falha("O e-mail \"{$e}\" não é válido.");
                    }
                }
            }],
            'timbre_telefones' => 'nullable|string|max:200',
            'timbre_instagram' => 'nullable|string|max:100',
            'timbre_mostrar_instagram' => 'nullable|boolean',
        ]);
        $antes = $unidade->only(array_keys($d));
        $d['timbre_mostrar_departamento'] = $r->boolean('timbre_mostrar_departamento');
        $d['timbre_mostrar_instagram'] = $r->boolean('timbre_mostrar_instagram');
        $unidade->update($d);
        $auditoria->registrar('configuracao', ['recurso_tipo' => 'ProtocoloUnidade', 'recurso_id' => $unidade->id,
            'recurso_descricao' => "Timbre do setor {$unidade->sigla}", 'antes' => $antes, 'depois' => $unidade->only(array_keys($d))]);

        return back()->with('success', 'Timbre do setor salvo. Os próximos documentos impressos já saem assim.');
    }
}
