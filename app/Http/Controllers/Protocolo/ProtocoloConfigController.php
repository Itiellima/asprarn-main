<?php

namespace App\Http\Controllers\Protocolo;

use App\Http\Controllers\Controller;
use App\Models\ProtocoloProcesso;
use App\Models\ProtocoloTipo;
use App\Models\ProtocoloUnidade;
use App\Models\Regional;
use App\Models\User;
use App\Services\AuditoriaService;
use App\Services\Protocolo\ProtocoloService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Configuração do protocolo: setores, quem trabalha em cada um e tipos de processo */
class ProtocoloConfigController extends Controller
{
    public function index()
    {
        return view('protocolo.config', [
            'unidades' => ProtocoloUnidade::with('usuarios:id,name', 'regional:id,nome')->orderBy('sigla')->get(),
            'tipos' => ProtocoloTipo::with('unidadeInicial')->orderBy('nome')->get(),
            'equipe' => $this->equipe()->with('roles:id,name', 'unidadesProtocolo:protocolo_unidades.id')->orderBy('name')->get(['users.id', 'users.name']),
            'regionais' => Regional::orderBy('nome')->get(['id', 'nome']),
            'tiposDocumento' => \App\Models\ProtocoloTipoDocumento::orderBy('grupo')->orderBy('ordem')->orderBy('nome')->get(),
            'campos' => \App\Models\ProtocoloTipoCampo::orderBy('tipo_id')->orderBy('ordem')->get()->groupBy('tipo_id'),
            'funcoes' => \App\Models\ProtocoloFuncao::orderBy('ordem')->orderBy('nome')->get(),
            'publicadores' => \App\Models\ProtocoloPublicador::with('funcao', 'usuario:id,name')->orderBy('id')->get(),
            'cargosDiretoria' => \App\Models\DiretoriaFuncao::orderBy('nome')->get(['id', 'nome']),
            'pessoasEquipe' => User::role([...ProtocoloService::PERFIS_EQUIPE, 'advogado', 'secretaria_juridica'])->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Campo a mais de um tipo de processo (Nº do BO, data do fato, valor...) */
    public function salvarCampo(Request $request, ?\App\Models\ProtocoloTipoCampo $campo = null)
    {
        $dados = $request->validate([
            'tipo_id' => [$campo ? 'nullable' : 'required', 'integer', 'exists:protocolo_tipos,id'],
            'rotulo' => ['required', 'string', 'max:120'],
            'formato' => ['required', Rule::in(array_keys(\App\Models\ProtocoloTipoCampo::FORMATOS))],
            'opcoes' => ['nullable', 'required_if:formato,lista', 'string', 'max:3000'],
            'obrigatorio' => ['nullable', 'boolean'],
            'associado_preenche' => ['nullable', 'boolean'],
            'ativo' => ['nullable', 'boolean'],
            'ordem' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], ['opcoes.required_if' => 'Escreva as opções da lista, uma por linha.']);
        foreach (['obrigatorio', 'associado_preenche'] as $b) {
            $dados[$b] = (bool) ($dados[$b] ?? false);
        }
        $dados['ativo'] = (bool) ($dados['ativo'] ?? !$campo);
        $dados['ordem'] = $dados['ordem'] ?? 100;

        if ($campo) {
            unset($dados['tipo_id']);
            $campo->update($dados);
        } else {
            \App\Models\ProtocoloTipoCampo::create($dados);
        }

        return back()->with('success', 'Campo salvo.')->withFragment('campos');
    }

    /** Função em processo (presidente da sindicância, relator, escrivão, membro de comissão...) */
    public function salvarFuncao(Request $request, ?\App\Models\ProtocoloFuncao $funcao = null)
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:80'],
            'pode_tramitar' => ['nullable', 'boolean'],
            'ativo' => ['nullable', 'boolean'],
            'ordem' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);
        $dados['pode_tramitar'] = (bool) ($dados['pode_tramitar'] ?? false);
        $dados['ativo'] = (bool) ($dados['ativo'] ?? !$funcao);
        $dados['ordem'] = $dados['ordem'] ?? 100;
        $funcao ? $funcao->update($dados) : \App\Models\ProtocoloFuncao::create($dados);

        return back()->with('success', 'Função salva.')->withFragment('funcoes');
    }

    /** Quem publica para os associados, além da Presidência: um cargo da Diretoria (quem estiver no mandato) ou uma pessoa */
    public function salvarPublicador(Request $request, AuditoriaService $auditoria, ?\App\Models\ProtocoloPublicador $publicador = null)
    {
        $dados = $request->validate([
            'quem' => [$publicador ? 'nullable' : 'required', 'string'],
            'tipos' => ['nullable', 'array'],
            'tipos.*' => ['string', Rule::exists('protocolo_tipos_documento', 'chave')],
            'ativo' => ['nullable', 'boolean'],
        ], ['quem.required' => 'Escolha o cargo ou a pessoa.']);
        $campos = ['tipos' => array_values($dados['tipos'] ?? []) ?: null, 'ativo' => (bool) ($dados['ativo'] ?? !$publicador)];

        if (!$publicador) {
            [$tipo, $id] = array_pad(explode(':', (string) $dados['quem'], 2), 2, null);
            abort_unless(in_array($tipo, ['cargo', 'pessoa'], true) && ctype_digit((string) $id), 422);
            $campos[$tipo === 'cargo' ? 'diretoria_funcao_id' : 'user_id'] = (int) $id;
            $publicador = \App\Models\ProtocoloPublicador::create($campos);
        } else {
            $publicador->update($campos);
        }
        $auditoria->registrar('configuracao_alterada', [
            'recurso_tipo' => 'ProtocoloPublicador', 'recurso_id' => $publicador->id,
            'recurso_descricao' => 'Quem publica para os associados: ' . ($publicador->funcao?->nome ?? $publicador->usuario?->name) . ' – ' . $publicador->descricaoTipos() . ($publicador->ativo ? '' : ' (desativado)'),
        ]);

        return back()->with('success', 'Permissão de publicação salva.')->withFragment('publicadores');
    }

    /** Tipos de documento (Ofício, Edital, Comprovante...): nome, grupo, modelo do texto; a chave nasce do nome e não muda */
    public function salvarTipoDocumento(Request $request, ?\App\Models\ProtocoloTipoDocumento $tipoDocumento = null)
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:80'],
            'grupo' => [$tipoDocumento ? 'nullable' : 'required', Rule::in(array_keys(\App\Models\ProtocoloTipoDocumento::GRUPOS))],
            'modelo' => ['nullable', 'string', 'max:60000'],
            'publicavel' => ['nullable', 'boolean'],
            'ativo' => ['nullable', 'boolean'],
            'ordem' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], ['nome.required' => 'Dê um nome ao tipo de documento.']);
        $dados['modelo'] = filled($dados['modelo'] ?? null) ? \App\Support\HtmlSeguro::limpar($dados['modelo']) : null;
        $dados['publicavel'] = (bool) ($dados['publicavel'] ?? false);
        $dados['ativo'] = (bool) ($dados['ativo'] ?? !$tipoDocumento);
        $dados['ordem'] = $dados['ordem'] ?? 500;

        if ($tipoDocumento) {
            unset($dados['grupo']);
            $tipoDocumento->update($dados);
        } else {
            $base = ($dados['grupo'] === 'externo' ? 'ext_' : '') . mb_substr(\Illuminate\Support\Str::slug($dados['nome'], '_'), 0, 14);
            $chave = $base;
            for ($i = 2; \App\Models\ProtocoloTipoDocumento::where('chave', $chave)->exists(); $i++) {
                $chave = mb_substr($base, 0, 17) . '_' . $i;
            }
            \App\Models\ProtocoloTipoDocumento::create($dados + ['chave' => $chave]);
        }

        return back()->with('success', 'Tipo de documento salvo.')->withFragment('tipos-documento');
    }

    /**
     * Quadro "Pessoas × Setores": membros[user_id][] = ids dos setores marcados.
     * "pessoas[]" lista quem estava no quadro, para saber quem ficou sem nenhuma caixa marcada.
     */
    public function salvarMembros(Request $request, AuditoriaService $auditoria)
    {
        $dados = $request->validate([
            'pessoas' => ['required', 'array'],
            'pessoas.*' => ['integer'],
            'membros' => ['nullable', 'array'],
            'membros.*' => ['array'],
            'membros.*.*' => ['integer'],
        ]);

        // Só quem pode aparecer no quadro: a equipe, ou quem já é membro (para poder tirar)
        $pessoas = $this->equipe()->whereIn('users.id', $dados['pessoas'])->with('unidadesProtocolo:protocolo_unidades.id')->get(['users.id', 'users.name']);
        $setores = ProtocoloUnidade::pluck('sigla', 'id');
        $mudancas = 0;

        DB::transaction(function () use ($pessoas, $dados, $setores, $auditoria, &$mudancas) {
            foreach ($pessoas as $pessoa) {
                $marcados = collect($dados['membros'][$pessoa->id] ?? [])->map(fn ($id) => (int) $id)
                    ->filter(fn ($id) => $setores->has($id))->unique()->values();
                // Vínculos "pelo cargo" não se mexem aqui: seguem o mandato (SetoresPorCargoService)
                $porCargo = $pessoa->unidadesProtocolo->filter(fn ($u) => $u->pivot?->por_cargo)->pluck('id');
                $atuais = $pessoa->unidadesProtocolo->pluck('id')->diff($porCargo);
                $marcados = $marcados->diff($porCargo);

                $entrar = $marcados->diff($atuais);
                $sair = $atuais->diff($marcados);
                if ($entrar->isEmpty() && $sair->isEmpty()) {
                    continue;
                }

                $pessoa->unidadesProtocolo()->attach($entrar->all());
                $pessoa->unidadesProtocolo()->detach($sair->all());
                // Quem está em setor recebe o perfil de setor (as telas do setor conferem este perfil); quem saiu de todos perde
                $temSetor = $pessoa->unidadesProtocolo()->exists();
                if ($temSetor && !$pessoa->hasRole('membro_setor')) {
                    $pessoa->assignRole('membro_setor');
                } elseif (!$temSetor && $pessoa->hasRole('membro_setor')) {
                    $pessoa->removeRole('membro_setor');
                }

                foreach ([['setor_incluido', $entrar, 'incluído no'], ['setor_removido', $sair, 'retirado do']] as [$evento, $ids, $texto]) {
                    foreach ($ids as $id) {
                        $mudancas++;
                        $auditoria->registrar($evento, [
                            'recurso_tipo' => 'User',
                            'recurso_id' => $pessoa->id,
                            'recurso_descricao' => "{$pessoa->name} {$texto} setor {$setores[$id]} do Protocolo",
                        ]);
                    }
                }
            }
        });

        return back()->with('success', $mudancas ? "Setores atualizados ({$mudancas} alteração(ões))." : 'Nenhuma alteração nos setores.');
    }

    /** Quem pode trabalhar no Protocolo (tem um perfil da equipe) e quem já está em algum setor */
    private function equipe()
    {
        return User::query()->where(fn ($q) => $q
            ->whereHas('roles', fn ($r) => $r->whereIn('name', ProtocoloService::PERFIS_EQUIPE))
            ->orWhereHas('unidadesProtocolo'));
    }

    public function salvarUnidade(Request $request, ?ProtocoloUnidade $unidade = null)
    {
        $dados = $request->validate([
            'sigla' => ['required', 'string', 'max:20', Rule::unique('protocolo_unidades', 'sigla')->ignore($unidade?->id)],
            'nome' => ['required', 'string', 'max:150'],
            'regional_id' => ['nullable', 'integer', 'exists:regionais,id'],
            'recebe_do_associado' => ['nullable', 'boolean'],
            'ativa' => ['nullable', 'boolean'],
            'tipo' => ['nullable', Rule::in(array_keys(ProtocoloUnidade::TIPOS))],
            'cargos' => ['nullable', 'array'], 'cargos.*' => ['integer', 'exists:diretoria_funcoes,id'],
        ]);

        $dados['sigla'] = mb_strtoupper($dados['sigla']);
        $dados['tipo'] = $dados['tipo'] ?? ($unidade->tipo ?? 'setor');
        $dados['cargos'] = array_values(array_map('intval', $dados['cargos'] ?? []));
        $dados['recebe_do_associado'] = (bool) ($dados['recebe_do_associado'] ?? false);
        $dados['ativa'] = (bool) ($dados['ativa'] ?? !$unidade);

        if ($unidade && !$dados['ativa'] && ProtocoloProcesso::whereHas('abertoEm', fn ($q) => $q->whereKey($unidade->id))->exists()) {
            return back()->with('error', "O setor {$unidade->sigla} ainda tem processos abertos. Envie ou conclua antes de desativar.");
        }

        // Os membros se escolhem no quadro "Pessoas × Setores"; salvar o setor não mexe neles
        $unidade ? $unidade->update($dados) : $unidade = ProtocoloUnidade::create($dados);
        // Quem ocupa os cargos ligados entra no setor agora (e quem não ocupa mais sai)
        app(\App\Services\Protocolo\SetoresPorCargoService::class)->sincronizar();

        return back()->with('success', "Setor {$unidade->sigla} salvo." . ($unidade->wasRecentlyCreated ? ' Marque quem trabalha nele no quadro "Pessoas × Setores".' : ''));
    }

    public function salvarTipo(Request $request, ?ProtocoloTipo $tipo = null)
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:150'],
            'prazo_dias' => ['nullable', 'integer', 'min:1', 'max:365'],
            'associado_pode_abrir' => ['nullable', 'boolean'],
            'nivel_acesso_padrao' => ['required', Rule::in(array_keys(ProtocoloProcesso::NIVEIS))],
            'unidade_inicial_id' => ['nullable', 'integer', 'exists:protocolo_unidades,id'],
            'ativo' => ['nullable', 'boolean'],
        ]);
        $dados['associado_pode_abrir'] = (bool) ($dados['associado_pode_abrir'] ?? false);
        $dados['ativo'] = (bool) ($dados['ativo'] ?? !$tipo);

        $tipo ? $tipo->update($dados) : ProtocoloTipo::create($dados);

        return back()->with('success', 'Tipo de processo salvo.');
    }
}
