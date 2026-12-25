<?php

namespace App\Services\Protocolo;

use App\Jobs\EnviarComunicadoAssociado;
use App\Models\Associado;
use App\Models\ProtocoloAnotacao;
use App\Models\ProtocoloAssinaturaPedido;
use App\Models\ProtocoloCiencia;
use App\Models\ProtocoloDocumento;
use App\Models\ProtocoloProcesso;
use App\Models\ProtocoloPublicacao;
use App\Models\ProtocoloPublicacaoDestinatario;
use App\Models\ProtocoloRelacionamento;
use App\Models\ProtocoloUnidade;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Ferramentas do Protocolo no estilo do SEI (25/12/2026):
 * assinatura em bloco e pedido de assinatura, publicação para os associados com ciência,
 * relacionamento e anexação de processos, ciência, acompanhamento especial e anotação do setor.
 */
class FerramentasService
{
    /** Quem publica para os associados: a Presidência e o admin */
    public const PUBLICAM = ['presidente', 'presidente_deliberativo', 'admin'];

    /** Espaço entre um WhatsApp e outro numa publicação em massa (evita bloqueio do número) */
    public const SEGUNDOS_ENTRE_WHATSAPP = 4;

    public function __construct(private ProtocoloService $protocolo)
    {
    }

    // ---------------------------------------------------------------- Assinatura

    /** Documentos que esperam a assinatura desta pessoa: pedidos para ela e rascunhos dos setores onde o processo está aberto */
    public function paraAssinar(User $user): Collection
    {
        $pedidos = ProtocoloAssinaturaPedido::pendentes()->where('user_id', $user->id)
            ->with(['documento.processo', 'solicitante:id,name'])->latest('id')->get()
            ->filter(fn ($p) => $p->documento && !$p->documento->cancelado())
            ->map(fn ($p) => ['doc' => $p->documento, 'pedido' => $p]);

        $minhas = $user->unidadesProtocolo()->pluck('protocolo_unidades.id');
        $rascunhos = ProtocoloDocumento::with('processo')->where('status', 'rascunho')->whereNull('arquivo')
            ->whereIn('unidade_id', $minhas)
            ->whereHas('processo', fn ($q) => $q->whereIn('status', ['aberto', 'sobrestado'])
                ->whereHas('abertoEm', fn ($a) => $a->whereIn('protocolo_unidades.id', $minhas)))
            ->whereDoesntHave('assinaturas', fn ($q) => $q->where('user_id', $user->id))
            ->latest('id')->get()
            ->map(fn ($d) => ['doc' => $d, 'pedido' => null]);

        return $pedidos->concat($rascunhos)->unique(fn ($i) => $i['doc']->id)->values();
    }

    /** Assina vários documentos com uma senha só. Devolve [assinados, falhas (documento => motivo)] */
    public function assinarEmBloco(User $user, array $ids, string $senha, ?string $cargo): array
    {
        if (!Hash::check($senha, $user->password)) {
            throw new DomainException('Senha incorreta. Nenhum documento foi assinado.');
        }

        $assinados = [];
        $falhas = [];
        foreach (ProtocoloDocumento::with('processo')->whereIn('id', $ids)->get() as $doc) {
            try {
                $this->protocolo->assinar($user, $doc, '', $cargo, true);
                $assinados[] = $doc->numeroDocumento();
            } catch (DomainException $e) {
                $falhas[$doc->numeroDocumento()] = $e->getMessage();
            }
        }

        return [$assinados, $falhas];
    }

    public function pedirAssinatura(User $user, ProtocoloDocumento $doc, User $alvo, ?string $cargo, ?string $mensagem): ProtocoloAssinaturaPedido
    {
        if ($doc->cancelado() || $doc->externo()) {
            throw new DomainException('Este documento não recebe assinatura no sistema.');
        }
        if (!$doc->processo->emTramitacao()) {
            throw new DomainException('O processo está concluído. Reabra-o para pedir assinaturas.');
        }
        if (!$this->protocolo->podeVer($user, $doc->processo)) {
            throw new DomainException('Você não tem acesso a este processo.');
        }
        if ($doc->assinaturas()->where('user_id', $alvo->id)->exists()) {
            throw new DomainException("{$alvo->name} já assinou este documento.");
        }
        if ($doc->pedidosAssinatura()->pendentes()->where('user_id', $alvo->id)->exists()) {
            throw new DomainException("Já há um pedido de assinatura para {$alvo->name} neste documento.");
        }
        if (!$alvo->hasAnyRole([...ProtocoloService::PERFIS_EQUIPE, 'comissao'])) {
            throw new DomainException('Só se pede assinatura a quem é da equipe do Protocolo.');
        }

        return DB::transaction(function () use ($user, $doc, $alvo, $cargo, $mensagem) {
            $pedido = $doc->pedidosAssinatura()->create([
                'user_id' => $alvo->id, 'solicitado_por' => $user->id, 'cargo' => $cargo, 'mensagem' => $mensagem,
            ]);
            $this->protocolo->andamento($doc->processo, 'assinatura_pedida',
                "Pedida a assinatura de {$alvo->name} no documento {$doc->numeroDocumento()} ({$doc->titulo}).", $user);

            return $pedido;
        });
    }

    public function cancelarPedido(User $user, ProtocoloAssinaturaPedido $pedido): void
    {
        if ($pedido->atendido_em || $pedido->cancelado_em) {
            throw new DomainException('Este pedido já foi atendido ou cancelado.');
        }
        if ((int) $pedido->solicitado_por !== (int) $user->id && !$user->hasAnyRole(ProtocoloService::GESTORES)) {
            throw new DomainException('Só quem fez o pedido (ou a Presidência) pode cancelá-lo.');
        }
        $pedido->update(['cancelado_em' => now()]);
    }

    // ---------------------------------------------------------------- Publicação para os associados

    /**
     * Quem publica para os associados: a Presidência (e o admin) sempre; além dela, quem estiver cadastrado em
     * Protocolo → Configurar → Quem publica: um cargo da Diretoria no mandato (ex.: Diretor de Comunicação Social,
     * qualquer tipo; Diretor Social, convênios) ou uma pessoa. Sem documento, diz se a pessoa publica algum tipo.
     */
    public function podePublicar(User $user, ?ProtocoloDocumento $doc = null): bool
    {
        if ($user->hasAnyRole(self::PUBLICAM)) {
            return true;
        }

        return $this->autorizacoesDePublicacao($user)
            ->contains(fn ($a) => !$doc || empty($a->tipos) || in_array($doc->especie, $a->tipos, true));
    }

    /** Autorizações de publicação que valem para a pessoa (pelo cargo atual na Diretoria ou pelo nome) */
    public function autorizacoesDePublicacao(User $user): Collection
    {
        $funcoes = $user->associado_id
            ? \App\Models\DiretoriaMembro::where('associado_id', $user->associado_id)->where('ativo', true)
                ->where(fn ($q) => $q->whereNull('fim_mandato')->orWhere('fim_mandato', '>=', now()->toDateString()))
                ->where(fn ($q) => $q->whereNull('inicio_mandato')->orWhere('inicio_mandato', '<=', now()->toDateString()))
                ->pluck('diretoria_funcoes_id')->filter()->all()
            : [];

        return \App\Models\ProtocoloPublicador::where('ativo', true)
            ->where(fn ($q) => $q->where('user_id', $user->id)->when($funcoes, fn ($q) => $q->orWhereIn('diretoria_funcao_id', $funcoes)))
            ->get();
    }

    /** Associados que recebem: ativos (fora do quadro não), de todas as regionais ou de uma */
    public function destinatarios(string $alcance, ?int $regionalId)
    {
        return Associado::withoutGlobalScopes()->whereNull('desfiliado_em')
            ->when($alcance === 'regional', fn ($q) => $q->where('regional_id', $regionalId));
    }

    public function publicar(User $user, ProtocoloDocumento $doc, array $dados): ProtocoloPublicacao
    {
        if (!$this->podePublicar($user, $doc)) {
            throw new DomainException('Você não está autorizado a publicar este tipo de documento. Quem publica é a Presidência e quem ela cadastrou em Protocolo → Configurar → Quem publica.');
        }
        if ($doc->cancelado() || $doc->rascunho() || $doc->externo()) {
            throw new DomainException('Só se publica documento escrito no sistema e já assinado.');
        }
        if ($doc->processo->nivel_acesso === 'sigiloso') {
            throw new DomainException('Documento de processo sigiloso não pode ser publicado.');
        }
        $alcance = $dados['alcance'] === 'regional' ? 'regional' : 'todos';
        $regionalId = $alcance === 'regional' ? (int) ($dados['regional_id'] ?? 0) : null;
        if ($alcance === 'regional' && !$regionalId) {
            throw new DomainException('Escolha a regional.');
        }
        $canais = array_values(array_intersect(['painel', 'email', 'whatsapp'], array_merge(['painel'], (array) ($dados['canais'] ?? []))));

        $pub = DB::transaction(function () use ($user, $doc, $dados, $alcance, $regionalId, $canais) {
            $pub = ProtocoloPublicacao::create([
                'documento_id' => $doc->id, 'processo_id' => $doc->processo_id,
                'titulo' => mb_substr(($dados['titulo'] ?? null) ?: $doc->especieDescricao() . ' – ' . $doc->titulo, 0, 250),
                'alcance' => $alcance, 'regional_id' => $regionalId,
                'exige_ciencia' => (bool) ($dados['exige_ciencia'] ?? true), 'no_site' => (bool) ($dados['no_site'] ?? false),
                'canais' => $canais, 'publicado_por' => $user->id, 'publicado_em' => now(),
            ]);

            // Um registro por associado (é ele que guarda visualização e ciência)
            $total = 0;
            $this->destinatarios($alcance, $regionalId)->select('id')->orderBy('id')->chunkById(500, function ($lote) use ($pub, &$total) {
                ProtocoloPublicacaoDestinatario::insert($lote->map(fn ($a) => ['publicacao_id' => $pub->id, 'associado_id' => $a->id])->all());
                $total += $lote->count();
            });
            $pub->update(['total_destinatarios' => $total]);

            $this->protocolo->andamento($doc->processo, 'publicacao',
                "Documento {$doc->numeroDocumento()} ({$doc->titulo}) publicado para {$total} associado(s): {$pub->alcanceDescricao()}"
                . ($pub->exige_ciencia ? ', com pedido de ciência' : '') . ($pub->no_site ? ', e no site' : '') . '.', $user);

            return $pub;
        });

        // E-mail e WhatsApp saem pela fila, espaçados (o painel do associado já mostra na hora)
        if (array_intersect(['email', 'whatsapp'], $canais)) {
            $atraso = 0;
            ProtocoloPublicacaoDestinatario::where('publicacao_id', $pub->id)->select('id')->orderBy('id')->chunkById(500, function ($lote) use ($pub, &$atraso) {
                foreach ($lote as $d) {
                    EnviarComunicadoAssociado::dispatch($d->id)->delay(now()->addSeconds($atraso));
                    $atraso += in_array('whatsapp', $pub->canais, true) ? self::SEGUNDOS_ENTRE_WHATSAPP : 1;
                }
            });
        }

        return $pub;
    }

    public function retirarPublicacao(User $user, ProtocoloPublicacao $pub, string $motivo): void
    {
        if (!$this->podePublicar($user, $pub->documento) ) {
            throw new DomainException('Você não está autorizado a retirar esta publicação.');
        }
        if ($pub->retirada_em) {
            throw new DomainException('Esta publicação já foi retirada.');
        }
        $pub->update(['retirada_em' => now(), 'retirada_por' => $user->id]);
        $this->protocolo->andamento($pub->processo, 'publicacao_retirada', "Publicação \"{$pub->titulo}\" retirada. Motivo: {$motivo}", $user);
    }

    /** Publicações que o associado recebeu (vigentes), as mais novas primeiro */
    public function doAssociado(int $associadoId)
    {
        return ProtocoloPublicacaoDestinatario::with('publicacao.documento')
            ->where('associado_id', $associadoId)
            ->whereHas('publicacao', fn ($q) => $q->vigentes())
            ->orderByDesc('id');
    }

    public function registrarVisualizacao(ProtocoloPublicacaoDestinatario $d): void
    {
        if (!$d->visualizado_em) {
            $d->update(['visualizado_em' => now()]);
        }
    }

    public function darCienciaAssociado(ProtocoloPublicacaoDestinatario $d, ?string $ip): void
    {
        if ($d->ciente_em) {
            return;
        }
        $d->update(['ciente_em' => now(), 'ciente_ip' => $ip, 'visualizado_em' => $d->visualizado_em ?? now()]);
    }

    // ---------------------------------------------------------------- Funções no processo (sindicância, PAD...)

    /**
     * Designa alguém para uma função no processo (presidente da comissão, relator, escrivão...).
     * Quem designa: a Presidência ou quem é de um setor onde o processo está aberto.
     * O designado vê o processo (mesmo sigiloso), inclui documentos, assina e dá ciência;
     * se a função "tramita", também envia, sobrestá, pede ao interessado e conclui.
     */
    public function designar(User $user, ProtocoloProcesso $p, User $alvo, \App\Models\ProtocoloFuncao $funcao, ?string $ato): \App\Models\ProtocoloDesignacao
    {
        $minhas = $user->unidadesProtocolo()->pluck('protocolo_unidades.id');
        if (!$user->hasAnyRole(ProtocoloService::PRESIDENCIA) && !$p->abertoEm()->whereIn('protocolo_unidades.id', $minhas)->exists()) {
            throw new DomainException('Só a Presidência ou um setor onde o processo está aberto designa funções.');
        }
        if (!$funcao->ativo) {
            throw new DomainException('Função desativada.');
        }
        if (\App\Models\ProtocoloDesignacao::ativas()->where('processo_id', $p->id)->where('user_id', $alvo->id)->where('funcao_id', $funcao->id)->exists()) {
            throw new DomainException("{$alvo->name} já está designado(a) como {$funcao->nome} neste processo.");
        }

        return DB::transaction(function () use ($user, $p, $alvo, $funcao, $ato) {
            $d = \App\Models\ProtocoloDesignacao::create(['processo_id' => $p->id, 'user_id' => $alvo->id, 'funcao_id' => $funcao->id, 'ato' => $ato, 'designado_por' => $user->id]);
            // Quem não é da equipe ganha o perfil "comissao": entra no Protocolo só para os processos em que foi designado
            if (!$alvo->hasAnyRole([...ProtocoloService::PERFIS_EQUIPE, 'advogado', 'estagiario', 'secretaria_juridica'])) {
                $alvo->assignRole('comissao');
            }
            $this->protocolo->andamento($p, 'designacao', "{$alvo->name} designado(a) como {$funcao->nome}" . ($ato ? " ({$ato})" : '') . '.', $user);

            return $d;
        });
    }

    public function revogarDesignacao(User $user, \App\Models\ProtocoloDesignacao $d, ?string $motivo): void
    {
        $p = ProtocoloProcesso::findOrFail($d->processo_id);
        $minhas = $user->unidadesProtocolo()->pluck('protocolo_unidades.id');
        if (!$user->hasAnyRole(ProtocoloService::PRESIDENCIA) && !$p->abertoEm()->whereIn('protocolo_unidades.id', $minhas)->exists()) {
            throw new DomainException('Só a Presidência ou um setor onde o processo está aberto revoga designações.');
        }
        if ($d->revogada_em) {
            throw new DomainException('Esta designação já foi revogada.');
        }
        DB::transaction(function () use ($user, $d, $p, $motivo) {
            $d->update(['revogada_em' => now(), 'revogada_por' => $user->id]);
            $alvo = $d->usuario;
            // Sem nenhuma designação ativa, o perfil "comissao" sai
            if ($alvo && $alvo->hasRole('comissao') && !\App\Models\ProtocoloDesignacao::ativas()->where('user_id', $alvo->id)->exists()) {
                $alvo->removeRole('comissao');
            }
            $this->protocolo->andamento($p, 'designacao', "Revogada a designação de {$alvo?->name} como {$d->funcao?->nome}" . ($motivo ? ". Motivo: {$motivo}" : '.'), $user);
        });
    }

    // ---------------------------------------------------------------- Campos a mais do tipo de processo

    /** Só valida (antes de abrir o processo, para não abrir com dado errado) */
    public function validarCampos(int $tipoId, array $valores, bool $soDoAssociado = false): void
    {
        $campos = \App\Models\ProtocoloTipoCampo::where('tipo_id', $tipoId)->where('ativo', true)
            ->when($soDoAssociado, fn ($q) => $q->where('associado_preenche', true))->get();
        if ($campos->isNotEmpty()) {
            \Illuminate\Support\Facades\Validator::make($valores, $campos->mapWithKeys(fn ($c) => ["c{$c->id}" => $c->regra()])->all(), [],
                $campos->mapWithKeys(fn ($c) => ["c{$c->id}" => $c->rotulo])->all())->validate();
        }
    }

    /** Valida e grava os campos a mais do tipo (na abertura ou na edição dos dados do processo) */
    public function gravarCampos(ProtocoloProcesso $p, array $valores, bool $soDoAssociado = false, ?User $user = null): void
    {
        $campos = \App\Models\ProtocoloTipoCampo::where('tipo_id', $p->tipo_id)->where('ativo', true)
            ->when($soDoAssociado, fn ($q) => $q->where('associado_preenche', true))->get();
        if ($campos->isEmpty()) {
            return;
        }
        $regras = $campos->mapWithKeys(fn ($c) => ["c{$c->id}" => $c->regra()])->all();
        $nomes = $campos->mapWithKeys(fn ($c) => ["c{$c->id}" => $c->rotulo])->all();
        $dados = \Illuminate\Support\Facades\Validator::make($valores, $regras, [], $nomes)->validate();

        $mudou = [];
        foreach ($campos as $c) {
            $novo = isset($dados["c{$c->id}"]) && $dados["c{$c->id}"] !== '' ? (string) $dados["c{$c->id}"] : null;
            $atual = \App\Models\ProtocoloProcessoCampo::firstOrNew(['processo_id' => $p->id, 'campo_id' => $c->id]);
            if ($atual->exists && $atual->valor === $novo) {
                continue;
            }
            if ($atual->exists) {
                $mudou[] = $c->rotulo;
            }
            $atual->valor = $novo;
            $atual->save();
        }
        if ($mudou && $user) {
            $this->protocolo->andamento($p, 'dados_alterados', 'Alterados os dados: ' . implode(', ', $mudou) . '.', $user);
        }
    }

    // ---------------------------------------------------------------- Relacionar e anexar

    public function relacionar(User $user, ProtocoloProcesso $p, string $numero, ?string $motivo): ProtocoloRelacionamento
    {
        $outro = $this->acharPorNumero($numero);
        if ($outro->id === $p->id) {
            throw new DomainException('Um processo não se relaciona com ele mesmo.');
        }
        if (!$this->protocolo->podeVer($user, $p) || !$this->protocolo->podeVer($user, $outro)) {
            throw new DomainException('Você precisa ter acesso aos dois processos para relacioná-los.');
        }
        $existe = ProtocoloRelacionamento::ativos()->where('tipo', 'relacionado')
            ->where(fn ($q) => $q->where(fn ($a) => $a->where('processo_id', $p->id)->where('relacionado_id', $outro->id))
                ->orWhere(fn ($a) => $a->where('processo_id', $outro->id)->where('relacionado_id', $p->id)))->exists();
        if ($existe) {
            throw new DomainException("Os processos {$p->numero} e {$outro->numero} já estão relacionados.");
        }

        return DB::transaction(function () use ($user, $p, $outro, $motivo) {
            $rel = ProtocoloRelacionamento::create(['processo_id' => $p->id, 'relacionado_id' => $outro->id, 'tipo' => 'relacionado', 'motivo' => $motivo, 'user_id' => $user->id]);
            $this->protocolo->andamento($p, 'relacionamento', "Relacionado ao processo {$outro->numero}" . ($motivo ? ". Motivo: {$motivo}" : '.'), $user);
            $this->protocolo->andamento($outro, 'relacionamento', "Relacionado ao processo {$p->numero}" . ($motivo ? ". Motivo: {$motivo}" : '.'), $user);

            return $rel;
        });
    }

    public function desfazerRelacionamento(User $user, ProtocoloRelacionamento $rel): void
    {
        if ($rel->desfeito_em || $rel->tipo !== 'relacionado') {
            throw new DomainException('Este relacionamento já foi desfeito.');
        }
        if (!$this->protocolo->podeVer($user, $rel->processo) && !$this->protocolo->podeVer($user, $rel->relacionado)) {
            throw new DomainException('Você não tem acesso a esses processos.');
        }
        DB::transaction(function () use ($user, $rel) {
            $rel->update(['desfeito_em' => now(), 'desfeito_por' => $user->id]);
            $this->protocolo->andamento($rel->processo, 'relacionamento', "Desfeito o relacionamento com o processo {$rel->relacionado->numero}.", $user);
            $this->protocolo->andamento($rel->relacionado, 'relacionamento', "Desfeito o relacionamento com o processo {$rel->processo->numero}.", $user);
        });
    }

    /**
     * Anexa outro processo a este (como no SEI): o anexado sai das caixas e passa a tramitar dentro do principal.
     * Os dois precisam estar abertos no setor de quem anexa.
     */
    public function anexar(User $user, ProtocoloProcesso $principal, ProtocoloUnidade $unidade, string $numero, ?string $motivo): ProtocoloProcesso
    {
        $anexo = $this->acharPorNumero($numero);
        if ($anexo->id === $principal->id) {
            throw new DomainException('Um processo não se anexa a ele mesmo.');
        }
        if ($principal->anexado_a_id) {
            throw new DomainException("O processo {$principal->numero} já está anexado a outro. Anexe ao processo principal.");
        }
        if ($anexo->anexados()->exists()) {
            throw new DomainException("O processo {$anexo->numero} tem processos anexados a ele e não pode ser anexado.");
        }
        $this->protocolo->exigirAbertoNaUnidade($user, $principal, $unidade);
        if (!$anexo->abertoEm()->whereKey($unidade->id)->exists() || !$anexo->emTramitacao()) {
            throw new DomainException("Para anexar, o processo {$anexo->numero} também precisa estar aberto no seu setor ({$unidade->sigla}).");
        }

        DB::transaction(function () use ($user, $principal, $unidade, $anexo, $motivo) {
            $anexo->abertoEm()->detach();
            $anexo->forceFill(['status' => 'anexado', 'anexado_a_id' => $principal->id])->save();
            ProtocoloRelacionamento::create(['processo_id' => $principal->id, 'relacionado_id' => $anexo->id, 'tipo' => 'anexado', 'motivo' => $motivo, 'user_id' => $user->id]);
            $this->protocolo->andamento($principal, 'anexacao', "Anexado o processo {$anexo->numero}" . ($motivo ? ". Motivo: {$motivo}" : '.'), $user, $unidade);
            $this->protocolo->andamento($anexo, 'anexacao', "Processo anexado ao {$principal->numero}. Passa a tramitar dentro dele.", $user, $unidade);
        });

        return $anexo->fresh();
    }

    /** Desanexar é exceção (no SEI também): só a Presidência; o processo volta aberto no setor de quem desanexa */
    public function desanexar(User $user, ProtocoloProcesso $anexo, ProtocoloUnidade $unidade, string $motivo): void
    {
        if (!$user->hasAnyRole(ProtocoloService::PRESIDENCIA)) {
            throw new DomainException('Só a Presidência pode desanexar um processo.');
        }
        if (!$anexo->anexado_a_id) {
            throw new DomainException('Este processo não está anexado.');
        }
        $principal = $anexo->anexadoA;

        DB::transaction(function () use ($user, $anexo, $unidade, $motivo, $principal) {
            $anexo->forceFill(['status' => 'aberto', 'anexado_a_id' => null])->save();
            $anexo->abertoEm()->syncWithoutDetaching([$unidade->id => ['enviado_por' => $user->id, 'enviado_em' => now(), 'recebido_por' => $user->id, 'recebido_em' => now()]]);
            $anexo->tramitou()->syncWithoutDetaching([$unidade->id]);
            ProtocoloRelacionamento::ativos()->where('tipo', 'anexado')->where('relacionado_id', $anexo->id)->update(['desfeito_em' => now(), 'desfeito_por' => $user->id]);
            $this->protocolo->andamento($principal, 'anexacao', "Desanexado o processo {$anexo->numero}. Motivo: {$motivo}", $user, $unidade);
            $this->protocolo->andamento($anexo, 'anexacao', "Processo desanexado do {$principal->numero} e reaberto no setor {$unidade->sigla}. Motivo: {$motivo}", $user, $unidade);
        });
    }

    // ---------------------------------------------------------------- Ciência, acompanhamento e anotação

    public function darCiencia(User $user, ProtocoloProcesso $p, ?ProtocoloDocumento $doc, ?ProtocoloUnidade $unidade): ProtocoloCiencia
    {
        if (!$this->protocolo->podeVer($user, $p)) {
            throw new DomainException('Você não tem acesso a este processo.');
        }
        if ($doc && (int) $doc->processo_id !== (int) $p->id) {
            throw new DomainException('Documento de outro processo.');
        }
        $jaDeu = ProtocoloCiencia::where('processo_id', $p->id)->where('user_id', $user->id)
            ->when($doc, fn ($q) => $q->where('documento_id', $doc->id), fn ($q) => $q->whereNull('documento_id'))->exists();
        if ($jaDeu) {
            throw new DomainException('Você já deu ciência' . ($doc ? ' neste documento.' : ' neste processo.'));
        }

        return DB::transaction(function () use ($user, $p, $doc, $unidade) {
            $c = ProtocoloCiencia::create(['processo_id' => $p->id, 'documento_id' => $doc?->id, 'user_id' => $user->id, 'unidade_id' => $unidade?->id]);
            $this->protocolo->andamento($p, 'ciencia', "Ciência de {$user->name}" . ($unidade ? " ({$unidade->sigla})" : '')
                . ($doc ? " no documento {$doc->numeroDocumento()} ({$doc->titulo})." : ' no processo.'), $user, $unidade);

            return $c;
        });
    }

    /** Liga ou desliga o acompanhamento especial; devolve true se passou a acompanhar */
    public function alternarAcompanhamento(User $user, ProtocoloProcesso $p, ?string $observacao = null): bool
    {
        $atual = DB::table('protocolo_acompanhamentos')->where('processo_id', $p->id)->where('user_id', $user->id);
        if ($atual->exists()) {
            $atual->delete();

            return false;
        }
        if (!$this->protocolo->podeVer($user, $p)) {
            throw new DomainException('Você não tem acesso a este processo.');
        }
        DB::table('protocolo_acompanhamentos')->insert(['processo_id' => $p->id, 'user_id' => $user->id, 'observacao' => $observacao, 'created_at' => now(), 'updated_at' => now()]);

        return true;
    }

    public function acompanha(User $user, ProtocoloProcesso $p): bool
    {
        return DB::table('protocolo_acompanhamentos')->where('processo_id', $p->id)->where('user_id', $user->id)->exists();
    }

    public function anotar(User $user, ProtocoloProcesso $p, ProtocoloUnidade $unidade, ?string $texto, bool $prioridade): void
    {
        if (!$user->unidadesProtocolo()->whereKey($unidade->id)->exists() && !$user->hasAnyRole(ProtocoloService::GESTORES)) {
            throw new DomainException('Só quem é do setor escreve a anotação dele.');
        }
        if (blank($texto)) {
            ProtocoloAnotacao::where('processo_id', $p->id)->where('unidade_id', $unidade->id)->delete();

            return;
        }
        ProtocoloAnotacao::updateOrCreate(['processo_id' => $p->id, 'unidade_id' => $unidade->id],
            ['texto' => mb_substr($texto, 0, 2000), 'prioridade' => $prioridade, 'user_id' => $user->id]);
    }

    private function acharPorNumero(string $numero): ProtocoloProcesso
    {
        $numero = trim($numero);
        // Aceita "123/2026", "000123/2026" ou só o número do ano atual
        if (preg_match('/^(\d{1,6})(?:\/(\d{4}))?$/', $numero, $m)) {
            $numero = str_pad($m[1], 6, '0', STR_PAD_LEFT) . '/' . ($m[2] ?? now()->year);
        }
        $p = ProtocoloProcesso::where('numero', $numero)->first();
        if (!$p) {
            throw new DomainException("Processo {$numero} não encontrado.");
        }

        return $p;
    }
}
