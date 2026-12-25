<?php

namespace App\Services\Ia;

use App\Models\Aprovacao;
use App\Models\Associado;
use App\Models\DocumentoAssociadoPedido;
use App\Models\Juridico\Caso;
use App\Models\ProtocoloProcesso;
use App\Models\ProtocoloTipoDocumento;
use App\Models\User;
use App\Services\AprovacaoService;
use App\Services\Documentos\DocumentoAssociadoService;
use App\Services\Juridico\CasoService;
use App\Services\Protocolo\ProtocoloService;
use App\Support\Opcoes;
use App\Services\Ia\IaService;
use DomainException;
use Illuminate\Support\Str;

/**
 * Ferramentas que o Claude (ou outra IA com MCP) usa no sistema, sempre em nome da pessoa dona da chave
 * e só com o que o perfil dela já permite. Ler e rascunhar: nada é assinado, enviado ou tramitado por aqui.
 * Processos e casos sigilosos não saem do sistema. CPF sai mascarado.
 */
class ConectorFerramentas
{
    /** Perfis que veem a lista e a ficha dos associados (os mesmos das telas de Associados) */
    private const VEEM_ASSOCIADOS = ['presidente', 'presidente_deliberativo', 'admin', 'moderador'];

    public function __construct(private ProtocoloService $protocolo)
    {
    }

    /** Definições no formato do MCP (tools/list) */
    public function definicoes(): array
    {
        $obj = fn (array $props = [], array $obrig = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $obrig];
        $txt = fn (string $d) => ['type' => 'string', 'description' => $d];

        return [
            ['name' => 'quem_sou_eu', 'description' => 'Mostra quem está usando o conector, os perfis e os setores do Protocolo dessa pessoa no sistema da ASPRA PM/RN.', 'inputSchema' => $obj()],
            ['name' => 'resumo_da_associacao', 'description' => 'Números gerais da ASPRA: associados no quadro, desfiliados, por situação militar e por regional.', 'inputSchema' => $obj()],
            ['name' => 'buscar_associados', 'description' => 'Procura associados por nome, matrícula ou CPF (mostra no máximo 20). Só para quem vê a tela de Associados.', 'inputSchema' => $obj(['texto' => $txt('Nome, parte do nome, matrícula ou CPF')], ['texto'])],
            ['name' => 'ver_associado', 'description' => 'Ficha resumida de um associado: dados funcionais, situação, protocolos, casos jurídicos que a pessoa pode ver e pedidos de documentos. Dados pessoais (CPF completo, RG, endereço, contatos, filiação) só vêm se a pessoa LIBERAR, dizendo o motivo (fica na auditoria com o nome dela). Só peça a liberação quando a pessoa pedir.', 'inputSchema' => $obj([
                'id' => ['type' => 'integer', 'description' => 'Número (id) do associado, vindo de buscar_associados'],
                'liberar_dados_pessoais' => ['type' => 'boolean', 'description' => 'true só quando a pessoa pedir expressamente os dados pessoais'],
                'motivo' => $txt('Motivo da liberação dito pela pessoa (obrigatório para liberar)'),
            ], ['id'])],
            ['name' => 'minhas_pendencias', 'description' => 'O que está esperando a pessoa: processos do Protocolo nos setores dela, autorizações e pedidos de documentos para decidir.', 'inputSchema' => $obj()],
            ['name' => 'buscar_processos', 'description' => 'Procura processos do Protocolo ASPRA que a pessoa pode ver, por número, assunto ou interessado.', 'inputSchema' => $obj(['texto' => $txt('Número (ex.: 000012/2026), assunto ou nome do interessado')], ['texto'])],
            ['name' => 'ver_processo', 'description' => 'Dados, andamentos e documentos de um processo do Protocolo (não sigiloso).', 'inputSchema' => $obj(['numero' => $txt('Número do processo, ex.: 000012/2026')], ['numero'])],
            ['name' => 'tipos_de_documento', 'description' => 'Lista os tipos de documento interno do Protocolo (ofício, despacho, memorando...) com a chave usada em rascunhar_documento.', 'inputSchema' => $obj()],
            ['name' => 'rascunhar_documento', 'description' => 'Cria um RASCUNHO de documento dentro de um processo do Protocolo, no setor da pessoa. Não assina nem tramita: a pessoa confere, ajusta e assina no sistema.', 'inputSchema' => $obj([
                'numero' => $txt('Número do processo'), 'tipo' => $txt('Chave do tipo de documento (veja tipos_de_documento)'),
                'titulo' => $txt('Título curto do documento'), 'texto' => $txt('Texto do documento. Separe os parágrafos com uma linha em branco.'),
            ], ['numero', 'tipo', 'titulo', 'texto'])],
            ['name' => 'buscar_casos_juridicos', 'description' => 'Procura casos do Jurídico que a pessoa pode ver, por número, título ou número do processo judicial.', 'inputSchema' => $obj(['texto' => $txt('Número do caso, título ou número do processo judicial')], ['texto'])],
            ['name' => 'ver_caso_juridico', 'description' => 'Dados, etapa e andamentos de um caso do Jurídico (não sigiloso).', 'inputSchema' => $obj(['numero' => $txt('Número do caso')], ['numero'])],
        ];
    }

    public function executar(User $user, string $nome, array $args): array
    {
        return match ($nome) {
            'quem_sou_eu' => $this->quemSouEu($user),
            'resumo_da_associacao' => $this->resumo(),
            'buscar_associados' => $this->buscarAssociados($user, (string) ($args['texto'] ?? '')),
            'ver_associado' => $this->verAssociado($user, (int) ($args['id'] ?? 0), !empty($args['liberar_dados_pessoais']), (string) ($args['motivo'] ?? '')),
            'minhas_pendencias' => $this->pendencias($user),
            'buscar_processos' => $this->buscarProcessos($user, (string) ($args['texto'] ?? '')),
            'ver_processo' => $this->verProcesso($user, (string) ($args['numero'] ?? '')),
            'tipos_de_documento' => ProtocoloTipoDocumento::where('grupo', 'interno')->where('ativo', true)->orderBy('ordem')->get(['chave', 'nome'])->toArray(),
            'rascunhar_documento' => $this->rascunhar($user, $args),
            'buscar_casos_juridicos' => $this->buscarCasos($user, (string) ($args['texto'] ?? '')),
            'ver_caso_juridico' => $this->verCaso($user, (string) ($args['numero'] ?? '')),
            default => throw new DomainException("Ferramenta desconhecida: {$nome}"),
        };
    }

    private function cpf(?string $cpf): ?string
    {
        $d = preg_replace('/\D/', '', (string) $cpf);

        return strlen($d) === 11 ? '***.' . substr($d, 3, 3) . '.' . substr($d, 6, 3) . '-**' : null;
    }

    private function link(string $rota, $param): string
    {
        return route($rota, $param);
    }

    private function quemSouEu(User $u): array
    {
        return ['nome' => $u->name, 'perfis' => $u->getRoleNames()->values(),
            'setores_do_protocolo' => $u->unidadesProtocolo()->get()->map(fn ($s) => "{$s->sigla} – {$s->nome}")->values(),
            'aviso' => 'O conector só lê e cria rascunhos. Assinar, enviar, tramitar e decidir é feito pela pessoa no sistema.'];
    }

    private function resumo(): array
    {
        $base = Associado::withoutGlobalScopes();

        return [
            'no_quadro' => (clone $base)->whereNull('desfiliado_em')->count(),
            'desfiliados' => (clone $base)->whereNotNull('desfiliado_em')->count(),
            'por_situacao_militar' => (clone $base)->whereNull('desfiliado_em')->selectRaw('situacao_militar, count(*) n')->groupBy('situacao_militar')->pluck('n', 'situacao_militar')
                ->mapWithKeys(fn ($n, $k) => [Opcoes::rotulo('situacao_militar', $k ?: null) ?? 'não informada' => $n]),
            'por_regional' => (clone $base)->whereNull('desfiliado_em')->leftJoin('regionais', 'regionais.id', '=', 'associados.regional_id')
                ->selectRaw("coalesce(regionais.nome, 'Sede') as regional, count(*) n")->groupBy('regional')->pluck('n', 'regional'),
        ];
    }

    private function exigirVerAssociados(User $u): void
    {
        if (!$u->hasAnyRole(self::VEEM_ASSOCIADOS)) {
            throw new DomainException('Seu perfil não vê a lista de associados.');
        }
    }

    private function buscarAssociados(User $u, string $texto): array
    {
        $this->exigirVerAssociados($u);
        $texto = trim($texto);
        if (mb_strlen($texto) < 3) {
            throw new DomainException('Digite pelo menos 3 letras ou números.');
        }
        $digitos = preg_replace('/\D/', '', $texto);
        $nivel2 = app(IaService::class)->config()->nivel() === 2;

        // Escopo da regional vale aqui (quem é de uma regional só vê a sua)
        return Associado::query()->with('regional')
            ->where(fn ($q) => $q->where('nome', 'like', "%{$texto}%")->orWhere('matricula', 'like', "%{$texto}%")
                ->when(strlen($digitos) >= 6, fn ($q) => $q->orWhere('cpf', 'like', "%{$digitos}%")))
            ->orderBy('nome')->limit(20)->get()
            ->map(fn ($a) => ['id' => $a->id, 'nome' => $a->nome, 'cpf' => $nivel2 ? $this->cpf($a->cpf) : null, 'matricula' => $nivel2 ? $a->matricula : null, 'graduacao' => $a->graduacao,
                'situacao_militar' => Opcoes::rotulo('situacao_militar', $a->situacao_militar), 'regional' => $a->regional?->nome ?? 'Sede',
                'no_quadro' => !$a->desfiliado_em, 'link' => $this->link('associado.show', $a->id)])->all();
    }

    private function verAssociado(User $u, int $id, bool $liberar = false, string $motivo = ''): array
    {
        $this->exigirVerAssociados($u);
        $a = Associado::query()->with('regional')->find($id);
        if (!$a) {
            throw new DomainException('Associado não encontrado (ou de outra regional).');
        }
        $ia = app(IaService::class);
        $config = $ia->config();
        $liberado = $ia->liberacao($u, $config, $liberar, $motivo);
        $nivel2 = $config->nivel() === 2;
        $casos = Caso::query()->whereHas('associados', fn ($q) => $q->where('associados.id', $a->id))->latest('id')->limit(20)->get()
            ->filter(fn ($c) => !$c->sigiloso && app(CasoService::class)->podeVer($u, $c));

        $pessoais = null;
        if ($liberado) {
            $ia->registrarLiberacao($u, 'ver_associado', null, null, $a, $motivo, 'conector');
            $a->loadMissing(['endereco', 'contato']);
            $pessoais = ['cpf' => $a->cpfFormatado(), 'rg' => trim(($a->rg ?? '') . ' ' . ($a->org_expedidor ?? '')), 'nascimento' => $a->dt_nasc?->format('d/m/Y'),
                'estado_civil' => $a->estado_civil, 'mae' => $a->nome_mae, 'pai' => $a->nome_pai, 'endereco' => $a->enderecoCompleto(),
                'celular' => $a->contato?->tel_celular, 'email' => $a->contato?->email,
                'aviso' => "Dados liberados por {$u->name}; a liberação ficou registrada na auditoria."];
        }

        return [
            'id' => $a->id, 'nome' => $a->nome, 'graduacao' => $a->graduacao,
            'cpf' => ($nivel2 || $liberado) ? $this->cpf($a->cpf) : null,
            'matricula' => ($nivel2 || $liberado) ? $a->matricula : null, 'nome_de_guerra' => ($nivel2 || $liberado) ? $a->nome_guerra : null,
            'opm' => ($nivel2 || $liberado) ? $a->opm : null, 'situacao_militar' => Opcoes::rotulo('situacao_militar', $a->situacao_militar),
            'dados_pessoais' => $pessoais ?? 'não liberados (nível de segurança ' . $config->nivel() . '). Para ver, a pessoa precisa pedir e dizer o motivo.',
            'categoria' => $a->categoriaDescricao(), 'filiado_em' => $a->dt_inclusao?->format('d/m/Y'),
            'desfiliado_em' => $a->desfiliado_em ? $a->desfiliado_em->format('d/m/Y') : null,
            'regional' => $a->regional?->nome ?? 'Sede',
            'protocolos' => $this->protocolo->visiveis($u)->where('interessado_associado_id', $a->id)->where('nivel_acesso', '!=', 'sigiloso')
                ->latest('id')->limit(20)->get()->map(fn ($p) => ['numero' => $p->numero, 'assunto' => $p->assunto, 'situacao' => $p->statusDescricao()])->values(),
            'casos_juridicos' => $casos->map(fn ($c) => ['numero' => $c->numero, 'titulo' => $c->titulo, 'etapa' => $c->etapaDescricao()])->values(),
            'pedidos_de_documentos' => DocumentoAssociadoPedido::with('tipo')->where('associado_id', $a->id)->latest()->limit(10)->get()
                ->map(fn ($p) => ['documento' => $p->tipo?->nome, 'situacao' => DocumentoAssociadoPedido::STATUS[$p->status] ?? $p->status, 'em' => $p->created_at->format('d/m/Y')])->values(),
            'link' => $this->link('associado.show', $a->id),
        ];
    }

    private function pendencias(User $u): array
    {
        $setores = $u->unidadesProtocolo()->pluck('protocolo_unidades.id');
        $caixa = ProtocoloProcesso::query()->whereHas('abertoEm', fn ($q) => $q->whereIn('protocolo_unidades.id', $setores))
            ->where('nivel_acesso', '!=', 'sigiloso')->with('tipo')->latest('id')->limit(30)->get();
        $aprov = app(AprovacaoService::class);
        $tipos = $aprov->tiposQueDecide($u);
        $docs = app(DocumentoAssociadoService::class)->tiposQueAutoriza($u);

        return [
            'processos_nos_meus_setores' => $caixa->map(fn ($p) => ['numero' => $p->numero, 'tipo' => $p->tipo?->nome, 'assunto' => $p->assunto, 'situacao' => $p->statusDescricao()])->values(),
            'autorizacoes_para_decidir' => $tipos ? Aprovacao::where('status', Aprovacao::PENDENTE)->whereIn('tipo', $tipos)->latest()->limit(30)->get()
                ->map(fn ($a) => ['tipo' => Aprovacao::TIPOS[$a->tipo] ?? $a->tipo, 'descricao' => $a->descricao, 'pedido_em' => $a->created_at?->format('d/m/Y H:i')])->values() : [],
            'pedidos_de_documentos_para_decidir' => $docs->isEmpty() ? [] : DocumentoAssociadoPedido::with(['tipo', 'associado'])->where('status', 'pendente')->whereIn('tipo_id', $docs)->latest()->limit(30)->get()
                ->map(fn ($p) => ['documento' => $p->tipo?->nome, 'associado' => $p->associado?->nome, 'finalidade' => $p->finalidade])->values(),
            'aviso' => 'Decidir, assinar e tramitar só no sistema: ' . route('dashboard'),
        ];
    }

    private function buscarProcessos(User $u, string $texto): array
    {
        $texto = trim($texto);
        if (mb_strlen($texto) < 3) {
            throw new DomainException('Digite pelo menos 3 caracteres.');
        }

        return $this->protocolo->visiveis($u)->where('nivel_acesso', '!=', 'sigiloso')->with('tipo')
            ->where(fn ($q) => $q->where('numero', 'like', "%{$texto}%")->orWhere('assunto', 'like', "%{$texto}%")
                ->orWhere('interessado_nome', 'like', "%{$texto}%")->orWhereHas('interessado', fn ($a) => $a->withoutGlobalScopes()->where('nome', 'like', "%{$texto}%")))
            ->latest('id')->limit(20)->get()
            ->map(fn ($p) => ['numero' => $p->numero, 'tipo' => $p->tipo?->nome, 'assunto' => $p->assunto, 'interessado' => $p->nomeInteressado(), 'situacao' => $p->statusDescricao()])->all();
    }

    private function processo(User $u, string $numero): ProtocoloProcesso
    {
        $p = ProtocoloProcesso::where('numero', trim($numero))->first();
        if (!$p || !$this->protocolo->podeVer($u, $p)) {
            throw new DomainException('Processo não encontrado ou você não tem acesso.');
        }
        if ($p->nivel_acesso === 'sigiloso') {
            throw new DomainException('Processo sigiloso: por segurança, não sai do sistema pelo conector.');
        }

        return $p;
    }

    private function verProcesso(User $u, string $numero): array
    {
        $p = $this->processo($u, $numero)->load(['tipo', 'andamentos', 'documentos', 'abertoEm']);

        return [
            'numero' => $p->numero, 'tipo' => $p->tipo?->nome, 'assunto' => $p->assunto, 'interessado' => $p->nomeInteressado(),
            'situacao' => $p->statusDescricao(), 'nivel_de_acesso' => $p->nivel_acesso,
            'aberto_nos_setores' => $p->abertoEm->map(fn ($s) => $s->sigla)->values(),
            'andamentos' => $p->andamentos->sortBy('id')->take(-50)->map(fn ($a) => ['em' => $a->created_at?->format('d/m/Y H:i'), 'por' => $a->user_nome, 'descricao' => $a->descricao])->values(),
            'documentos' => $p->documentos->whereNull('cancelado_em')->map(fn ($d) => [
                'numero' => $d->numeroDocumento(), 'tipo' => $d->especieDescricao(), 'titulo' => $d->titulo, 'situacao' => $d->status,
                'texto' => Str::limit(trim(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>'], "\n", (string) $d->conteudo)))), 4000),
            ])->values(),
            'link' => $this->link('protocolo.show', $p),
        ];
    }

    private function rascunhar(User $u, array $args): array
    {
        $p = $this->processo($u, (string) ($args['numero'] ?? ''));
        $meus = $u->unidadesProtocolo()->pluck('protocolo_unidades.id')->all();
        $designado = (bool) $this->protocolo->designacao($u, $p);
        $unidade = $p->abertoEm()->get()->first(fn ($s) => $designado || in_array($s->id, $meus));
        if (!$unidade) {
            throw new DomainException('O processo não está aberto em nenhum setor seu. Só dá para escrever nele quando estiver no seu setor.');
        }
        $texto = trim((string) ($args['texto'] ?? ''));
        if ($texto === '') {
            throw new DomainException('O texto está vazio.');
        }
        $html = collect(preg_split("/\n\s*\n/", $texto))->filter(fn ($l) => trim($l) !== '')
            ->map(fn ($l) => '<p>' . nl2br(e(trim($l)), false) . '</p>')->implode('');
        $doc = $this->protocolo->criarDocumento($u, $p, $unidade, [
            'especie' => (string) ($args['tipo'] ?? ''), 'titulo' => mb_substr(trim((string) ($args['titulo'] ?? 'Rascunho')), 0, 200) . ' (rascunho feito com IA)',
            'conteudo' => $html,
        ]);

        return ['criado' => true, 'documento' => $doc->numeroDocumento(), 'situacao' => 'rascunho – a pessoa precisa conferir e assinar no sistema',
            'link' => $this->link('protocolo.show', $p)];
    }

    private function buscarCasos(User $u, string $texto): array
    {
        $texto = trim($texto);
        if (mb_strlen($texto) < 3) {
            throw new DomainException('Digite pelo menos 3 caracteres.');
        }
        $servico = app(CasoService::class);

        return Caso::query()->where(fn ($q) => $q->where('numero', 'like', "%{$texto}%")->orWhere('titulo', 'like', "%{$texto}%")->orWhere('numero_processo', 'like', "%{$texto}%"))
            ->latest('id')->limit(40)->get()->filter(fn ($c) => !$c->sigiloso && $servico->podeVer($u, $c))->take(20)
            ->map(fn ($c) => ['numero' => $c->numero, 'titulo' => $c->titulo, 'etapa' => $c->etapaDescricao(), 'processo_judicial' => $c->numero_processo])->values()->all();
    }

    private function verCaso(User $u, string $numero): array
    {
        $c = Caso::with(['tipo', 'andamentos'])->where('numero', trim($numero))->first();
        if (!$c || !app(CasoService::class)->podeVer($u, $c)) {
            throw new DomainException('Caso não encontrado ou você não tem acesso.');
        }
        if ($c->sigiloso) {
            throw new DomainException('Caso sigiloso: por segurança, não sai do sistema pelo conector.');
        }

        return [
            'numero' => $c->numero, 'titulo' => $c->titulo, 'tipo' => $c->tipo?->nome, 'etapa' => $c->etapaDescricao(),
            'processo_judicial' => $c->numero_processo, 'orgao' => $c->orgao, 'resumo' => $c->resumo,
            'andamentos' => $c->andamentos->sortBy('id')->take(-50)->map(fn ($a) => ['em' => $a->created_at?->format('d/m/Y'), 'por' => $a->user_nome, 'descricao' => $a->descricao])->values(),
        ];
    }
}
