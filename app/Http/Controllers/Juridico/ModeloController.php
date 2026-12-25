<?php

namespace App\Http\Controllers\Juridico;

use App\Http\Controllers\Controller;
use App\Models\Juridico\Modelo;
use App\Models\Juridico\TipoCaso;
use App\Services\Juridico\CasoService;
use App\Services\Juridico\GeradorPeca;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Biblioteca de modelos de peças (Word e, se houver, Visual Law). Cadastram: advogados, presidente e admin. */
class ModeloController extends Controller
{
    public function __construct(private CasoService $servico, private GeradorPeca $gerador)
    {
    }

    public function index(Request $request)
    {
        abort_unless($this->servico->ehEquipe($request->user()), 403);

        return view('juridico.modelos.index', [
            'modelos' => Modelo::with('tipo')->orderBy('categoria')->orderBy('nome')->get(),
            'tipos' => TipoCaso::orderBy('nome')->get(),
            'podeCadastrar' => $this->podeCadastrar($request),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->podeCadastrar($request), 403);
        $d = $this->validar($request, true);

        $modelo = new Modelo($d + ['criado_por' => $request->user()->id, 'versao' => 1]);
        $avisos = $this->guardarArquivos($request, $modelo);
        $modelo->save();

        return redirect()->route('juridico.modelos.index')->with('success', "Modelo \"{$modelo->nome}\" cadastrado com " . count($modelo->campos ?? []) . ' campo(s).')
            ->with('aviso', $avisos ?: null);
    }

    public function update(Request $request, Modelo $modelo)
    {
        abort_unless($this->podeCadastrar($request), 403);
        $d = $this->validar($request, false);

        $modelo->fill($d);
        if ($request->hasFile('arquivo_word') || $request->hasFile('arquivo_visual_law')) {
            $modelo->versao++;
        }
        $avisos = $this->guardarArquivos($request, $modelo);
        $modelo->save();

        return back()->with('success', "Modelo \"{$modelo->nome}\" atualizado (versão {$modelo->versao}).")->with('aviso', $avisos ?: null);
    }

    // ---------- Modelos em texto (escritos no sistema, no editor) ----------

    public function novoTexto(Request $request)
    {
        abort_unless($this->podeCadastrar($request), 403);

        return view('juridico.modelos.texto', ['m' => new Modelo(['ativo' => true]), 'tipos' => TipoCaso::orderBy('nome')->get()]);
    }

    public function editarTexto(Request $request, Modelo $modelo)
    {
        abort_unless($this->podeCadastrar($request), 403);

        return view('juridico.modelos.texto', ['m' => $modelo, 'tipos' => TipoCaso::orderBy('nome')->get()]);
    }

    public function salvarTexto(Request $request, ?Modelo $modelo = null)
    {
        abort_unless($this->podeCadastrar($request), 403);
        $d = $request->validate([
            'nome' => ['required', 'string', 'max:200'],
            'categoria' => ['required', Rule::in(array_keys(Modelo::CATEGORIAS))],
            'tipo_id' => ['nullable', 'exists:jur_tipos_caso,id'],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'instrucoes_ia' => ['nullable', 'string', 'max:6000'],
            'conteudo_html' => ['nullable', 'string', 'max:400000'],
        ]);
        $html = \App\Support\HtmlSeguro::limpar($d['conteudo_html'] ?? '');
        if (trim(strip_tags($html)) === '' && blank($d['instrucoes_ia'] ?? null)) {
            return back()->withInput()->with('error', 'Escreva o texto do modelo ou, ao menos, as orientações para a IA.');
        }
        preg_match_all('/\$\{([a-z_.]+)\}/i', $this->gerador->juntarCampos($html), $m);
        $dados = ['nome' => $d['nome'], 'categoria' => $d['categoria'], 'tipo_id' => $d['tipo_id'] ?? null, 'descricao' => $d['descricao'] ?? null,
            'instrucoes_ia' => $d['instrucoes_ia'] ?? null, 'conteudo_html' => $html ?: null, 'campos' => array_values(array_unique($m[1])), 'ativo' => $request->boolean('ativo', true)];
        if ($modelo?->exists) {
            $modelo->fill($dados);
            if ($modelo->isDirty('conteudo_html')) {
                $modelo->versao++;
            }
            $modelo->save();
        } else {
            $modelo = Modelo::create($dados + ['versao' => 1, 'criado_por' => $request->user()->id]);
        }

        return redirect()->route('juridico.modelos.index')->with('success', "Modelo \"{$modelo->nome}\" salvo (versão {$modelo->versao}).");
    }

    public function baixar(Request $request, Modelo $modelo, string $versao)
    {
        abort_unless($this->servico->ehEquipe($request->user()), 403);
        $arq = $versao === 'visual_law' ? $modelo->arquivo_visual_law : $modelo->arquivo_word;
        abort_unless($arq && Storage::disk(CasoService::DISCO)->exists($arq), 404);

        return Storage::disk(CasoService::DISCO)->download($arq, Str::slug($modelo->nome) . ($versao === 'visual_law' ? '-visual-law' : '') . '.docx');
    }

    private function podeCadastrar(Request $request): bool
    {
        return $request->user()->hasAnyRole(['advogado', 'presidente', 'admin']);
    }

    private function validar(Request $request, bool $novo): array
    {
        return $request->validate([
            'nome' => ['required', 'string', 'max:200'],
            'categoria' => ['required', Rule::in(array_keys(Modelo::CATEGORIAS))],
            'tipo_id' => ['nullable', 'exists:jur_tipos_caso,id'],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'ativo' => ['nullable', 'boolean'],
            'arquivo_word' => [$novo ? 'required' : 'nullable', 'file', 'max:20480'],
            'arquivo_visual_law' => ['nullable', 'file', 'max:20480'],
            'instrucoes_ia' => ['nullable', 'string', 'max:6000'],
        ], ['arquivo_word.required' => 'Anexe o modelo em Word (.docx).']) + ['ativo' => $request->boolean('ativo', true)];
    }

    /** Guarda os .docx e anota os campos que o modelo usa; avisa campos que o sistema não conhece */
    private function guardarArquivos(Request $request, Modelo $modelo): ?string
    {
        $desconhecidos = [];
        foreach (['arquivo_word', 'arquivo_visual_law'] as $campo) {
            /** @var UploadedFile|null $arq */
            $arq = $request->file($campo);
            if (!$arq) {
                continue;
            }
            if ($this->servico->tipoReal($arq) !== 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
                abort(back()->with('error', 'O modelo precisa ser um arquivo Word .docx (no Word: Salvar como → Documento do Word).'));
            }
            $caminho = CasoService::PASTA . '/modelos/' . Str::uuid() . '.docx';
            Storage::disk(CasoService::DISCO)->put($caminho, $arq->get());
            $modelo->{$campo} = $caminho;

            $campos = $this->gerador->camposDoModelo($arq->getRealPath());
            if ($campo === 'arquivo_word') {
                $modelo->campos = $campos;
            }
            $desconhecidos = array_merge($desconhecidos, array_diff(array_map('strtolower', $campos), array_keys(GeradorPeca::CAMPOS)));
        }

        return $desconhecidos ? 'Campos que o sistema não conhece (ficarão como estão no documento): ' . implode(', ', array_unique($desconhecidos)) . '. Confira a grafia na lista de campos.' : null;
    }
}
