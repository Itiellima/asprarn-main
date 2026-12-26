<?php

namespace App\Http\Controllers\Juridico;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\Juridico\Caso;
use App\Models\Juridico\Documento;
use App\Models\Juridico\Modelo;
use App\Models\User;
use App\Services\AuditoriaService;
use App\Services\Juridico\CasoService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DocumentoController extends Controller
{
    public function __construct(private CasoService $servico)
    {
    }

    public function store(Request $request, Caso $caso)
    {
        $d = $request->validate([
            'arquivos' => ['required', 'array', 'max:20'],
            'arquivos.*' => ['file', 'max:' . (config('juridico.max_upload_mb') * 1024)],
            'titulo' => ['nullable', 'string', 'max:250'],
            'categoria' => ['required', Rule::in(array_keys(Documento::CATEGORIAS))],
            'exigido' => ['nullable', 'string', 'max:250'],
            'visivel_associado' => ['nullable', 'boolean'],
        ], ['arquivos.required' => 'Escolha o arquivo.']);

        try {
            foreach ($request->file('arquivos') as $i => $arq) {
                $titulo = !empty($d['titulo']) ? $d['titulo'] . (count($request->file('arquivos')) > 1 ? ' (' . ($i + 1) . ')' : '') : pathinfo($arq->getClientOriginalName(), PATHINFO_FILENAME);
                $this->servico->enviarDocumento($request->user(), $caso, $arq, ['titulo' => $titulo] + $d);
            }
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Documento(s) juntado(s) ao caso.');
    }

    public function baixar(Request $request, Documento $documento, AuditoriaService $auditoria)
    {
        abort_unless($this->servico->podeVer($request->user(), $documento->caso), 403);
        abort_unless(Storage::disk(CasoService::DISCO)->exists($documento->arquivo), 404);

        $auditoria->registrar('baixou', ['recurso_tipo' => 'Documento', 'recurso_id' => $documento->id, 'recurso_descricao' => $documento->descricaoAuditoria()], $request->user());
        $nome = Str::slug($documento->titulo) . '.' . pathinfo($documento->arquivo, PATHINFO_EXTENSION);

        return $request->boolean('ver') && in_array($documento->mime, ['application/pdf', 'image/jpeg', 'image/png'], true)
            ? Storage::disk(CasoService::DISCO)->response($documento->arquivo, $nome)
            : Storage::disk(CasoService::DISCO)->download($documento->arquivo, $nome);
    }

    public function assinar(Request $request, Documento $documento)
    {
        $d = $request->validate(['senha' => ['required', 'string']], ['senha.required' => 'Digite sua senha para assinar.']);

        return $this->executar(fn () => $this->servico->assinar($request->user(), $documento, $d['senha']), 'Assinatura registrada.');
    }

    public function cancelar(Request $request, Documento $documento)
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:2000']]);

        return $this->executar(fn () => $this->servico->cancelarDocumento($request->user(), $documento, $d['motivo']), 'Documento cancelado (continua no histórico).');
    }

    public function gerarPeca(Request $request, Caso $caso)
    {
        $d = $request->validate([
            'modelo_id' => ['required', 'exists:jur_modelos,id'],
            'associado_id' => ['nullable', 'integer'],
            'advogado_id' => ['nullable', 'exists:users,id'],
            'versao' => ['required', Rule::in(['word', 'visual_law', 'ambas'])],
        ]);
        $modelo = Modelo::findOrFail($d['modelo_id']);
        $associado = !empty($d['associado_id']) ? $caso->associados()->whereKey($d['associado_id'])->first() : $caso->associados()->first();
        $advogado = !empty($d['advogado_id']) ? User::find($d['advogado_id']) : $caso->responsaveis()->wherePivot('papel', 'advogado')->first();

        try {
            $versoes = $d['versao'] === 'ambas' ? ['word', 'visual_law'] : [$d['versao']];
            $faltando = [];
            foreach ($versoes as $v) {
                if ($v === 'visual_law' && !$modelo->arquivo_visual_law && $d['versao'] === 'ambas') {
                    continue;
                }
                $r = $this->servico->gerarPeca($request->user(), $caso, $modelo, $associado, $advogado, $v);
                $faltando = array_merge($faltando, $r['faltando']);
            }
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $msg = 'Peça gerada e guardada no caso como rascunho. Baixe, revise no Word e, se mudar algo, junte a versão final como "Peça".';
        $faltando = array_unique($faltando);

        return back()->with('success', $msg)->with('aviso', $faltando
            ? 'Campos sem dado no cadastro (saíram como "________"): ' . implode(', ', array_map(fn ($c) => \App\Services\Juridico\GeradorPeca::CAMPOS[$c] ?? $c, $faltando)) . '.'
            : null);
    }

    public function organizar(Request $request, Caso $caso)
    {
        $d = $request->validate(['ordem' => ['nullable', 'array'], 'ordem.*' => ['nullable', 'integer', 'min:1', 'max:999']]);
        $ordem = collect($d['ordem'] ?? [])->map(fn ($v) => $v === null || $v === '' ? null : (int) $v)->all();

        return $this->executar(fn () => $this->servico->organizarProtocolo($request->user(), $caso, $ordem), 'Pasta para protocolo organizada.');
    }

    public function zip(Request $request, Caso $caso)
    {
        try {
            $arquivo = $this->servico->zipProtocolo($request->user(), $caso);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return response()->download($arquivo, 'protocolo-' . Str::slug($caso->numero) . '.zip')->deleteFileAfterSend();
    }

    private function executar(callable $acao, string $sucesso)
    {
        try {
            $acao();
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $sucesso);
    }
}
