<?php

namespace App\Http\Controllers\Admin\Gestao;

use App\Http\Controllers\Controller;
use App\Services\AuditoriaService;
use App\Support\Opcoes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Administração → Cadastros do sistema: listas editáveis e atalhos para tudo o que se configura pelas telas */
class CadastrosController extends Controller
{
    public function index()
    {
        return view('cadastros.index', [
            'catalogo' => Opcoes::catalogo(),
            'linhas' => DB::table('listas_opcoes')->orderBy('ordem')->orderBy('id')->get()->groupBy('lista'),
            'documentos' => \App\Models\DocumentoAssociadoTipo::orderBy('ordem')->get(),
            'cargosDiretoria' => \App\Models\DiretoriaFuncao::orderBy('nome')->get(['id', 'nome']),
            'pessoasEquipe' => \App\Models\User::whereHas('roles', fn ($q) => $q->whereIn('name', [...\App\Services\Protocolo\ProtocoloService::PERFIS_EQUIPE, 'advogado', 'secretaria_juridica']))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Declarações que o associado baixa: disponível, exige autorização, quem autoriza (além da Presidência) e prazo */
    public function salvarDocumentos(Request $request, AuditoriaService $auditoria)
    {
        $dados = $request->validate([
            'docs' => ['array'],
            'docs.*.nome' => ['required', 'string', 'max:150'],
            'docs.*.descricao' => ['nullable', 'string', 'max:300'],
            'docs.*.disponivel' => ['nullable', 'boolean'],
            'docs.*.exige_autorizacao' => ['nullable', 'boolean'],
            'docs.*.diretoria_funcao_id' => ['nullable', 'integer', 'exists:diretoria_funcoes,id'],
            'docs.*.responsavel_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'docs.*.validade_dias' => ['nullable', 'integer', 'min:1', 'max:365'],
            'docs.*.ordem' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);
        $mudancas = [];
        foreach ($dados['docs'] ?? [] as $id => $d) {
            $tipo = \App\Models\DocumentoAssociadoTipo::find((int) $id);
            if (!$tipo) {
                continue;
            }
            $tipo->fill([
                'nome' => trim($d['nome']), 'descricao' => $d['descricao'] ?? null,
                'disponivel' => (bool) ($d['disponivel'] ?? false), 'exige_autorizacao' => (bool) ($d['exige_autorizacao'] ?? false),
                'diretoria_funcao_id' => $d['diretoria_funcao_id'] ?? null, 'responsavel_user_id' => $d['responsavel_user_id'] ?? null,
                'validade_dias' => (int) ($d['validade_dias'] ?? 30), 'ordem' => (int) ($d['ordem'] ?? $tipo->ordem),
            ]);
            if ($tipo->isDirty()) {
                $mudancas[] = $tipo->nome . ' (' . implode(', ', array_keys($tipo->getDirty())) . ')';
                $tipo->save();
            }
        }
        if ($mudancas) {
            $auditoria->registrar('configuracao_alterada', [
                'recurso_tipo' => 'DocumentoAssociadoTipo', 'recurso_id' => null,
                'recurso_descricao' => 'Documentos do associado: ' . implode('; ', $mudancas),
            ]);
        }

        return redirect()->route('cadastros.index')->withFragment('documentos')->with('success', $mudancas ? 'Documentos do associado salvos.' : 'Nada mudou.');
    }

    public function salvar(Request $request, AuditoriaService $auditoria, string $lista)
    {
        $catalogo = Opcoes::catalogo();
        abort_unless(isset($catalogo[$lista]), 404);
        $dados = $request->validate([
            'itens' => ['array'],
            'itens.*.rotulo' => ['required', 'string', 'max:150'],
            'itens.*.ordem' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'itens.*.ativo' => ['nullable', 'boolean'],
            'itens.*.vota' => ['nullable', 'boolean'],
            'novo' => ['nullable', 'string', 'max:150'],
        ], ['itens.*.rotulo.required' => 'Nenhuma opção pode ficar sem nome.']);

        $mudancas = [];
        DB::transaction(function () use ($lista, $dados, $catalogo, &$mudancas) {
            foreach ($dados['itens'] ?? [] as $id => $item) {
                $linha = DB::table('listas_opcoes')->where('lista', $lista)->where('id', (int) $id)->first();
                if (!$linha) {
                    continue;
                }
                $extra = $linha->extra ? (json_decode($linha->extra, true) ?: []) : [];
                if ($lista === 'categoria_associado') {
                    $extra['vota'] = (bool) ($item['vota'] ?? false);
                }
                $novo = [
                    'rotulo' => trim($item['rotulo']),
                    'ordem' => (int) ($item['ordem'] ?? $linha->ordem),
                    'ativo' => $linha->fixo ? true : (bool) ($item['ativo'] ?? false), // opção fixa não se desativa
                    'extra' => $extra ? json_encode($extra) : null,
                ];
                if ($novo['rotulo'] !== $linha->rotulo || (bool) $novo['ativo'] !== (bool) $linha->ativo || $novo['ordem'] !== (int) $linha->ordem || $novo['extra'] !== $linha->extra) {
                    DB::table('listas_opcoes')->where('id', $linha->id)->update($novo + ['updated_at' => now()]);
                    $mudancas[] = $linha->rotulo . ($novo['rotulo'] !== $linha->rotulo ? " → {$novo['rotulo']}" : '') . ($novo['ativo'] ? '' : ' (desativada)');
                }
            }

            if (filled($dados['novo'] ?? null)) {
                abort_unless($catalogo[$lista][2], 422, 'Esta lista não aceita opções novas.');
                $base = Str::limit(Str::slug($dados['novo'], '_'), 50, '');
                $chave = $base ?: 'opcao';
                for ($i = 2; DB::table('listas_opcoes')->where('lista', $lista)->where('chave', $chave)->exists(); $i++) {
                    $chave = "{$base}_{$i}";
                }
                DB::table('listas_opcoes')->insert(['lista' => $lista, 'chave' => $chave, 'rotulo' => trim($dados['novo']),
                    'ordem' => (int) DB::table('listas_opcoes')->where('lista', $lista)->max('ordem') + 10, 'ativo' => true, 'fixo' => false,
                    'created_at' => now(), 'updated_at' => now()]);
                $mudancas[] = 'nova opção: ' . trim($dados['novo']);
            }
        });

        if ($mudancas) {
            $auditoria->registrar('configuracao_alterada', [
                'recurso_tipo' => 'ListaOpcoes', 'recurso_id' => null,
                'recurso_descricao' => $catalogo[$lista][0] . ': ' . implode('; ', $mudancas),
            ]);
        }

        return redirect()->route('cadastros.index')->withFragment($lista)->with('success', $mudancas ? 'Lista "' . $catalogo[$lista][0] . '" salva.' : 'Nada mudou.');
    }

    public function novoDocumento()
    {
        return view('cadastros.documento-modelo', ['tipo' => new \App\Models\DocumentoAssociadoTipo()]);
    }

    public function criarDocumento(Request $request, AuditoriaService $auditoria)
    {
        $dados = $this->validarModelo($request, true);
        $base = Str::limit(Str::slug($dados['nome']), 50, '') ?: 'documento';
        $chave = $base;
        for ($i = 2; \App\Models\DocumentoAssociadoTipo::where('chave', $chave)->exists(); $i++) {
            $chave = "{$base}-{$i}";
        }
        $tipo = \App\Models\DocumentoAssociadoTipo::create([
            'chave' => $chave, 'nome' => $dados['nome'], 'descricao' => $dados['descricao'] ?? null, 'modelo' => $dados['modelo'],
            'do_sistema' => false, 'disponivel' => true, 'exige_autorizacao' => true, 'validade_dias' => 30,
            'ordem' => (int) \App\Models\DocumentoAssociadoTipo::max('ordem') + 10,
        ]);
        $auditoria->registrar('configuracao_alterada', ['recurso_tipo' => 'DocumentoAssociadoTipo', 'recurso_id' => $tipo->id,
            'recurso_descricao' => "Documento do associado criado: {$tipo->nome}"]);

        return redirect()->route('cadastros.index')->withFragment('documentos')->with('success', "Documento \"{$tipo->nome}\" criado.");
    }

    public function editarModelo(\App\Models\DocumentoAssociadoTipo $tipo)
    {
        return view('cadastros.documento-modelo', compact('tipo'));
    }

    public function salvarModelo(Request $request, AuditoriaService $auditoria, \App\Models\DocumentoAssociadoTipo $tipo)
    {
        $dados = $this->validarModelo($request, !$tipo->do_sistema);
        $tipo->update(['nome' => $dados['nome'], 'descricao' => $dados['descricao'] ?? null, 'modelo' => $dados['modelo'] ?: null]);
        $auditoria->registrar('configuracao_alterada', ['recurso_tipo' => 'DocumentoAssociadoTipo', 'recurso_id' => $tipo->id,
            'recurso_descricao' => "Texto do documento do associado alterado: {$tipo->nome}"]);

        return redirect()->route('cadastros.index')->withFragment('documentos')->with('success', "Texto de \"{$tipo->nome}\" salvo.");
    }

    /** Exclui o documento. Se já foi pedido, não apaga (guarda o histórico): oriente a desmarcar "Disponível". */
    public function excluirDocumento(AuditoriaService $auditoria, \App\Models\DocumentoAssociadoTipo $tipo)
    {
        if ($tipo->pedidos()->exists()) {
            return redirect()->route('cadastros.index')->withFragment('documentos')
                ->withErrors(['documento' => "\"{$tipo->nome}\" já foi pedido por associados e fica no histórico. Para tirar da Minha Página, desmarque \"Disponível\"."]);
        }
        $nome = $tipo->nome;
        $auditoria->registrar('configuracao_alterada', ['recurso_tipo' => 'DocumentoAssociadoTipo', 'recurso_id' => $tipo->id,
            'recurso_descricao' => "Documento do associado excluído: {$nome}"]);
        $tipo->delete();

        return redirect()->route('cadastros.index')->withFragment('documentos')->with('success', "Documento \"{$nome}\" excluído.");
    }

    private function validarModelo(Request $request, bool $textoObrigatorio): array
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:150'],
            'descricao' => ['nullable', 'string', 'max:300'],
            'modelo' => ['nullable', 'string', 'max:200000'],
        ]);
        $dados['modelo'] = \App\Support\HtmlSeguro::limpar((string) ($dados['modelo'] ?? ''));
        if ($textoObrigatorio && trim(strip_tags($dados['modelo'])) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['modelo' => 'Escreva o texto do documento.']);
        }
        if (trim(strip_tags($dados['modelo'])) === '') {
            $dados['modelo'] = '';
        }

        return $dados;
    }
}
