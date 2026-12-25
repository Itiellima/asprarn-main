<?php

namespace App\Http\Controllers\Juridico;

use App\Http\Controllers\Controller;
use App\Models\Juridico\Caso;
use App\Models\Juridico\Modelo;
use App\Models\User;
use App\Services\Ia\IaService;
use App\Services\Juridico\CasoService;
use App\Services\Juridico\GeradorPeca;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Peças com IA dentro do caso: a IA redige (sem ver os dados pessoais), o sistema preenche os dados,
 * o advogado revisa no editor e guarda no caso como rascunho em Word — ou guarda o texto como modelo.
 */
class PecaIaController extends Controller
{
    public function __construct(private IaService $ia, private CasoService $casos)
    {
    }

    public function gerar(Request $request, Caso $caso)
    {
        $d = $request->validate([
            'modelo_id' => ['nullable', 'exists:jur_modelos,id'],
            'associado_id' => ['nullable', 'integer'],
            'advogado_id' => ['nullable', 'exists:users,id'],
            'instrucao' => ['nullable', 'string', 'max:6000'],
            'fatos' => ['nullable', 'string', 'max:20000'],
            'liberar_dados' => ['nullable', 'boolean'],
            'motivo_liberacao' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $this->casos->exigirAgir($request->user(), $caso);
            $associado = !empty($d['associado_id']) ? $caso->associados()->whereKey($d['associado_id'])->first() : $caso->associados()->first();
            $advogado = !empty($d['advogado_id']) ? User::find($d['advogado_id']) : $caso->responsaveis()->wherePivot('papel', 'advogado')->first();
            $modelo = !empty($d['modelo_id']) ? Modelo::find($d['modelo_id']) : null;
            $r = $this->ia->redigirPeca($request->user(), $caso, $associado, $advogado, $modelo, (string) ($d['instrucao'] ?? ''), (string) ($d['fatos'] ?? ''),
                !empty($d['liberar_dados']) ? (string) ($d['motivo_liberacao'] ?? '') : null);
        } catch (DomainException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json([
            'html' => $r['html'],
            'faltando' => array_map(fn ($c) => GeradorPeca::CAMPOS[$c] ?? $c, $r['faltando']),
            'aviso' => 'Peça redigida por IA: confira fatos, citações marcadas com [CONFERIR] e dados antes de assinar.',
        ]);
    }

    /** Guarda o texto revisado no caso (rascunho em Word) ou na biblioteca de modelos */
    public function salvar(Request $request, Caso $caso)
    {
        $d = $request->validate([
            'conteudo' => ['required', 'string', 'max:400000'],
            'titulo' => ['required', 'string', 'max:180'],
            'acao' => ['required', Rule::in(['caso', 'modelo'])],
            'timbre_id' => ['nullable', 'exists:jur_modelos,id'],
            'categoria' => ['nullable', Rule::in(array_keys(Modelo::CATEGORIAS))],
        ]);
        try {
            $this->casos->exigirAgir($request->user(), $caso);
            if ($d['acao'] === 'modelo') {
                abort_unless($request->user()->hasAnyRole(['advogado', 'presidente', 'admin']), 403, 'Quem cadastra modelos: advogados, presidente e admin.');
                // No modelo, os dados deste associado voltam a ser campos, para servir a outros casos
                $html = $this->voltarCampos(\App\Support\HtmlSeguro::limpar($d['conteudo']), $caso);
                $m = Modelo::create(['nome' => $d['titulo'], 'categoria' => $d['categoria'] ?? 'outro', 'tipo_id' => $caso->tipo_id,
                    'conteudo_html' => $html, 'versao' => 1, 'ativo' => true, 'criado_por' => $request->user()->id, 'campos' => $this->camposUsados($html)]);

                return back()->with('success', "Texto guardado como modelo \"{$m->nome}\" em Modelos de peças. Confira lá se os dados do associado viraram campos.");
            }
            $doc = $this->casos->salvarPecaHtml($request->user(), $caso, $d['conteudo'], $d['titulo'], !empty($d['timbre_id']) ? Modelo::find($d['timbre_id']) : null, 'ia');
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Peça guardada no caso como rascunho em Word: {$doc->titulo}. Baixe, revise e assine.");
    }

    /** Troca de volta os dados dos associados do caso pelos campos ${...} (para o texto virar modelo) */
    private function voltarCampos(string $html, Caso $caso): string
    {
        $gerador = app(GeradorPeca::class);
        foreach ($caso->associados as $a) {
            $valores = $gerador->valores($caso, $a, null, now());
            // do mais longo para o mais curto, para não trocar pedaços
            uasort($valores, fn ($x, $y) => mb_strlen((string) $y) <=> mb_strlen((string) $x));
            foreach ($valores as $campo => $valor) {
                if (!str_starts_with($campo, 'associado.') || mb_strlen((string) $valor) < 4) {
                    continue;
                }
                $html = str_replace(e((string) $valor), '${' . $campo . '}', $html);
            }
        }

        return $html;
    }

    private function camposUsados(string $html): array
    {
        preg_match_all('/\$\{([a-z_.]+)\}/i', $html, $m);

        return array_values(array_unique($m[1]));
    }
}
