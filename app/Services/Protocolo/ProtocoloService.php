<?php

namespace App\Services\Protocolo;

use App\Jobs\EnviarAvisoProtocolo;
use App\Models\ProtocoloAndamento;
use App\Models\ProtocoloDocumento;
use App\Models\ProtocoloDocumentoAssinatura;
use App\Models\ProtocoloNotificacao;
use App\Models\ProtocoloProcesso;
use App\Models\ProtocoloTipo;
use App\Models\ProtocoloUnidade;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Protocolo ASPRA (Fase 5), no estilo do SEI.
 *
 * Quem vê um processo:
 *  - público:  toda a equipe (quem tem setor no protocolo) e os presidentes/admin;
 *  - restrito: os setores por onde ele passou, os presidentes e o admin;
 *  - sigiloso: as pessoas credenciadas, os membros dos setores onde ele está aberto agora
 *              e a Presidência (Presidente Executivo e Presidente do Conselho Deliberativo).
 * O interessado (associado) vê o processo dele, mas só os documentos e andamentos liberados para ele.
 *
 * Quem age (incluir documento, enviar, concluir): membro de um setor onde o processo está aberto.
 */
class ProtocoloService
{
    /**
     * SeaweedFS (bucket privado "documentos"): o disco local do container é apagado a cada deploy,
     * e estes arquivos são documentos dos processos dos associados.
     */
    public const DISCO = 'documentos';

    /** Mesmo limite do upload_max_filesize do PHP do container (docker/php.ini); o envio inteiro vai até 20 MB (post_max_size) */
    public const TAMANHO_MAX_MB = 10;

    /**
     * Níveis de acesso (25/12/2026): só o Presidente Executivo e o Presidente do Conselho Deliberativo veem todos os
     * setores. O perfil "admin" é técnico (configura o sistema) e não vê documentos dos setores.
     */
    public const GESTORES = ['presidente', 'presidente_deliberativo'];

    /** Perfis que abrem o Protocolo (routes/web/protocolo.php); só eles entram no quadro de setores */
    public const PERFIS_EQUIPE = ['presidente', 'presidente_deliberativo', 'admin', 'moderador', 'financeiro', 'conselho_fiscal', 'membro_setor'];

    /** A Presidência vê todos os processos, inclusive os sigilosos (decisão do presidente) */
    public const PRESIDENCIA = ['presidente', 'presidente_deliberativo'];

    public const ARQUIVOS_ACEITOS = ['application/pdf', 'image/jpeg', 'image/png'];

    /** Aviso por WhatsApp: espera para juntar andamentos seguidos e horário permitido (das 8h às 21h) */
    public const ESPERA_AVISO_MIN = 2;
    public const AVISO_HORA_INICIO = 8;
    public const AVISO_HORA_FIM = 21;

    // ------------------------------------------------------------------ acesso

    public function unidadesDo(User $user): Collection
    {
        return $user->unidadesProtocolo()->where('ativa', true)->orderBy('sigla')->get();
    }

    public function ehEquipe(User $user): bool
    {
        return $user->hasAnyRole(self::GESTORES) || $user->unidadesProtocolo()->exists();
    }

    public function ehInteressado(User $user, ProtocoloProcesso $p): bool
    {
        return $user->associado_id !== null && (int) $p->interessado_associado_id === (int) $user->associado_id;
    }

    /** Designação ativa da pessoa no processo (presidente da comissão, relator, escrivão...) */
    public function designacao(User $user, ProtocoloProcesso $p): ?\App\Models\ProtocoloDesignacao
    {
        return \App\Models\ProtocoloDesignacao::with('funcao')->ativas()->where('processo_id', $p->id)->where('user_id', $user->id)->first();
    }

    public function podeVer(User $user, ProtocoloProcesso $p): bool
    {
        $minhas = $user->unidadesProtocolo()->pluck('protocolo_unidades.id');

        // Designado no processo (sindicância/PAD...) vê o processo, mesmo sigiloso
        if ($this->designacao($user, $p)) {
            return true;
        }

        // Quem recebeu pedido de assinatura de um documento do processo pode abri-lo (como o bloco de assinatura do SEI)
        if (\App\Models\ProtocoloAssinaturaPedido::where('user_id', $user->id)->whereNull('cancelado_em')
            ->whereHas('documento', fn ($q) => $q->where('processo_id', $p->id))->exists()) {
            return true;
        }
        // Processo anexado: vale o acesso ao principal
        if ($p->anexado_a_id && $p->anexadoA && $this->podeVer($user, $p->anexadoA)) {
            return true;
        }

        return match ($p->nivel_acesso) {
            // Cada setor vê só os seus: público ou restrito, só quem passou pelo setor da pessoa (e a Presidência)
            'publico', 'restrito' => $user->hasAnyRole(self::GESTORES) || $p->tramitou()->whereIn('protocolo_unidades.id', $minhas)->exists(),
            'sigiloso' => $user->hasAnyRole(self::PRESIDENCIA)
                || $p->credenciados()->where('users.id', $user->id)->exists()
                || $p->abertoEm()->whereIn('protocolo_unidades.id', $minhas)->exists(),
            default => false,
        };
    }

    /** Filtra uma consulta de processos pelo que o usuário pode ver */
    public function visiveis(User $user): Builder
    {
        $minhas = $user->unidadesProtocolo()->pluck('protocolo_unidades.id')->all();
        $gestor = $user->hasAnyRole(self::GESTORES);

        if ($user->hasAnyRole(self::PRESIDENCIA)) {
            return ProtocoloProcesso::query();
        }

        return ProtocoloProcesso::query()->where(function (Builder $q) use ($minhas, $gestor, $user) {
            $q->whereHas('designacoes', fn ($d) => $d->where('user_id', $user->id)->whereNull('revogada_em'))
                ->orWhere(fn ($q) => $q->whereIn('nivel_acesso', ['publico', 'restrito'])->when(!$gestor, fn ($q) => $q->whereHas('tramitou', fn ($t) => $t->whereIn('protocolo_unidades.id', $minhas))))
                ->orWhere(fn ($q) => $q->where('nivel_acesso', 'sigiloso')->where(fn ($q) => $q
                    ->whereHas('credenciados', fn ($c) => $c->where('users.id', $user->id))
                    ->orWhereHas('abertoEm', fn ($a) => $a->whereIn('protocolo_unidades.id', $minhas))));
        });
    }

    /** A unidade em que o usuário está agindo precisa ser dele e o processo tem de estar aberto nela */
    public function exigirAbertoNaUnidade(User $user, ProtocoloProcesso $p, ProtocoloUnidade $unidade): void
    {
        // Quem foi designado no processo (escrivão, relator...) age nele onde ele estiver aberto, sem ser do setor
        if (!$user->unidadesProtocolo()->whereKey($unidade->id)->exists() && !$this->designacao($user, $p)) {
            throw new DomainException("Você não faz parte do setor {$unidade->sigla}.");
        }
        if (!$p->abertoEm()->whereKey($unidade->id)->exists()) {
            throw new DomainException("O processo não está aberto no setor {$unidade->sigla}. Para agir nele, o processo precisa ser enviado ou reaberto aqui.");
        }
    }

    /** Enviar, concluir, sobrestar e pedir ao interessado: quem é do setor, ou designado com função que tramita (ex.: presidente da comissão) */
    public function exigirPoderDeTramitar(User $user, ProtocoloProcesso $p, ProtocoloUnidade $unidade): void
    {
        if ($user->unidadesProtocolo()->whereKey($unidade->id)->exists()) {
            return;
        }
        $d = $this->designacao($user, $p);
        if (!$d || !$d->funcao?->pode_tramitar) {
            throw new DomainException('A sua função neste processo' . ($d ? " ({$d->funcao?->nome})" : '') . ' não permite tramitá-lo. Você pode incluir documentos, assinar e dar ciência.');
        }
    }

    /** Credenciais e nível de acesso: só quem é do setor */
    private function exigirMembro(User $user, ProtocoloUnidade $unidade): void
    {
        if (!$user->unidadesProtocolo()->whereKey($unidade->id)->exists()) {
            throw new DomainException("Só quem é do setor {$unidade->sigla} faz isso.");
        }
    }

    // ------------------------------------------------------------------ abertura

    public function abrir(User $user, ProtocoloUnidade $unidade, array $dados): ProtocoloProcesso
    {
        if (!$user->unidadesProtocolo()->whereKey($unidade->id)->exists()) {
            throw new DomainException("Você não faz parte do setor {$unidade->sigla}.");
        }

        $tipo = ProtocoloTipo::where('ativo', true)->findOrFail($dados['tipo_id']);

        return DB::transaction(function () use ($user, $unidade, $dados, $tipo) {
            $p = $this->novoProcesso([
                'tipo_id' => $tipo->id,
                'assunto' => $dados['assunto'],
                'especificacao' => $dados['especificacao'] ?? null,
                'interessado_associado_id' => $dados['interessado_associado_id'] ?? null,
                'interessado_nome' => $dados['interessado_nome'] ?? null,
                'nivel_acesso' => $dados['nivel_acesso'] ?? $tipo->nivel_acesso_padrao,
                'unidade_geradora_id' => $unidade->id,
                'aberto_por' => $user->id,
            ]);

            $this->abrirNaUnidade($p, $unidade, $user, recebido: true);
            if ($p->nivel_acesso === 'sigiloso') {
                $p->credenciados()->attach($user->id, ['concedida_por' => $user->id, 'concedida_em' => now()]);
            }

            $this->andamento($p, 'abertura', "Processo aberto no setor {$unidade->sigla} por {$user->name}.", $user, $unidade, null, true);

            return $p;
        });
    }

    /** O associado protocola um requerimento pela área dele */
    /** Distribuição do Plantão: o processo nasce no setor PLANTÃO e já vai para o setor de destino (a receber) */
    public function abrirPeloPlantao(User $user, ProtocoloUnidade $plantao, ProtocoloUnidade $destino, ProtocoloTipo $tipo, array $dados, ?string $despacho): ProtocoloProcesso
    {
        return DB::transaction(function () use ($user, $plantao, $destino, $tipo, $dados, $despacho) {
            $p = $this->novoProcesso($dados + ['tipo_id' => $tipo->id, 'nivel_acesso' => $tipo->nivel_acesso_padrao, 'unidade_geradora_id' => $plantao->id, 'aberto_por' => $user->id]);
            $p->tramitou()->syncWithoutDetaching([$plantao->id]);
            $this->abrirNaUnidade($p, $destino, $user, recebido: false);
            $this->andamento($p, 'abertura', "Processo aberto pela distribuição do Plantão por {$user->name}.", $user, $plantao, null, true);
            $this->andamento($p, 'envio', "Enviado ao setor {$destino->sigla}" . ($despacho ? ": {$despacho}" : '.'), $user, $plantao, $destino);

            return $p;
        });
    }

    public function abrirPeloAssociado(User $user, array $dados, array $anexos, string $senha): ProtocoloProcesso
    {
        if (!$user->associado_id) {
            throw new DomainException('Seu usuário não está ligado a um cadastro de associado.');
        }
        $this->conferirSenha($user, $senha);

        $tipo = ProtocoloTipo::where('ativo', true)->where('associado_pode_abrir', true)->findOrFail($dados['tipo_id']);
        $unidade = $tipo->unidadeInicial ?? ProtocoloUnidade::where('ativa', true)->where('recebe_do_associado', true)->first();

        if (!$unidade) {
            throw new DomainException('O protocolo ainda não tem um setor para receber pedidos dos associados. Avise a ASPRA.');
        }

        foreach ($anexos as $a) {
            $this->exigirArquivo($a);
        }

        return DB::transaction(function () use ($user, $dados, $anexos, $tipo, $unidade) {
            $p = $this->novoProcesso([
                'tipo_id' => $tipo->id,
                'assunto' => $dados['assunto'],
                'interessado_associado_id' => $user->associado_id,
                'nivel_acesso' => $tipo->nivel_acesso_padrao,
                'unidade_geradora_id' => $unidade->id,
                'aberto_por' => $user->id,
                'aberto_pelo_associado' => true,
            ]);

            $this->abrirNaUnidade($p, $unidade, null, recebido: false);
            $this->andamento($p, 'abertura', "Requerimento protocolado pelo associado {$user->name}. Encaminhado ao setor {$unidade->sigla}.", $user, null, $unidade, true);

            $this->documentoDoInteressado($p, $user, $dados['assunto'], $dados['texto'], $anexos);

            return $p;
        });
    }

    // ------------------------------------------------------------------ documentos

    public function criarDocumento(User $user, ProtocoloProcesso $p, ProtocoloUnidade $unidade, array $dados): ProtocoloDocumento
    {
        $this->exigirAbertoNaUnidade($user, $p, $unidade);

        if (!\App\Models\ProtocoloTipoDocumento::where('chave', $dados['especie'])->where('grupo', 'interno')->where('ativo', true)->exists()) {
            throw new DomainException('Tipo de documento inválido ou desativado.');
        }

        $doc = $p->documentos()->create([
            'ordem' => $this->proximaOrdem($p),
            'especie' => $dados['especie'],
            'titulo' => $dados['titulo'],
            // Editor com formatação: guarda só o HTML permitido (negrito, listas, tabela...)
            'conteudo' => \App\Support\HtmlSeguro::limpar($dados['conteudo']),
            'formato' => 'html',
            'unidade_id' => $unidade->id,
            'autor_id' => $user->id,
            'visivel_interessado' => (bool) ($dados['visivel_interessado'] ?? false),
            'timbre_departamento' => array_key_exists('timbre_departamento', $dados) ? (bool) $dados['timbre_departamento'] : null,
            'status' => 'rascunho',
        ]);

        $this->andamento($p, 'documento_gerado', "Gerado o documento {$doc->numeroDocumento()} ({$doc->especieDescricao()}: {$doc->titulo}).", $user, $unidade);

        return $doc;
    }

    public function editarRascunho(User $user, ProtocoloDocumento $doc, array $dados): void
    {
        if (!$doc->rascunho() || $doc->assinaturas()->exists()) {
            throw new DomainException('Documento já assinado não pode ser alterado. Se houver erro, cancele-o com o motivo e gere outro.');
        }
        $this->exigirAbertoNaUnidade($user, $doc->processo, $doc->unidade);

        $doc->update([
            'titulo' => $dados['titulo'],
            'conteudo' => \App\Support\HtmlSeguro::limpar($dados['conteudo']),
            'formato' => 'html',
            'visivel_interessado' => (bool) ($dados['visivel_interessado'] ?? false),
            'timbre_departamento' => array_key_exists('timbre_departamento', $dados) ? (bool) $dados['timbre_departamento'] : null,
        ]);
    }

    public function excluirRascunho(User $user, ProtocoloDocumento $doc): void
    {
        if (!$doc->rascunho() || $doc->assinaturas()->exists()) {
            throw new DomainException('Só é possível excluir rascunho que ninguém assinou. Documento assinado se cancela, com motivo.');
        }
        $this->exigirAbertoNaUnidade($user, $doc->processo, $doc->unidade);

        $this->andamento($doc->processo, 'documento_excluido', "Excluído o rascunho {$doc->numeroDocumento()} ({$doc->titulo}).", $user, $doc->unidade);
        $doc->delete();
    }

    /** Assinatura com senha. Depois da primeira assinatura o texto fica travado; outras pessoas podem assinar também. */
    public function assinar(User $user, ProtocoloDocumento $doc, string $senha, ?string $cargo, bool $senhaJaConferida = false): ProtocoloDocumentoAssinatura
    {
        if ($doc->cancelado() || $doc->externo()) {
            throw new DomainException('Este documento não recebe assinatura no sistema.');
        }
        if (!$doc->processo->emTramitacao()) {
            throw new DomainException('O processo está concluído. Reabra-o para assinar documentos.');
        }
        if (!$this->podeVer($user, $doc->processo)) {
            throw new DomainException('Você não tem acesso a este processo.');
        }
        if ($doc->assinaturas()->where('user_id', $user->id)->exists()) {
            throw new DomainException('Você já assinou este documento.');
        }
        if (!$senhaJaConferida) {
            $this->conferirSenha($user, $senha);
        }

        return DB::transaction(function () use ($user, $doc, $cargo) {
            $assinatura = $doc->assinaturas()->create([
                'user_id' => $user->id,
                'nome' => $user->name,
                'cargo' => $cargo,
                'codigo' => $this->novoCodigo(),
                'hash' => $doc->hashConteudo(),
                'ip' => request()?->ip(),
                'assinado_em' => now(),
            ]);

            if ($doc->rascunho()) {
                $doc->forceFill(['status' => 'assinado', 'finalizado_em' => now(), 'hash' => $doc->hashConteudo()])->save();
            }

            // Pedido de assinatura para esta pessoa (lista "Para assinar") fica atendido
            \App\Models\ProtocoloAssinaturaPedido::where('documento_id', $doc->id)->where('user_id', $user->id)->pendentes()->update(['atendido_em' => now()]);

            $this->andamento($doc->processo, 'documento_assinado', "Documento {$doc->numeroDocumento()} ({$doc->especieDescricao()}: {$doc->titulo}) assinado por {$user->name}"
                . ($cargo ? ", {$cargo}" : '') . '.', $user, null, null, $doc->visivel_interessado);

            return $assinatura;
        });
    }

    /** Documento de fora (PDF ou imagem) juntado ao processo */
    public function juntarExterno(User $user, ProtocoloProcesso $p, ProtocoloUnidade $unidade, UploadedFile $arquivo, string $titulo, bool $visivel, ?string $tipo = null): ProtocoloDocumento
    {
        $this->exigirAbertoNaUnidade($user, $p, $unidade);
        $this->exigirArquivo($arquivo);
        if ($tipo && !\App\Models\ProtocoloTipoDocumento::where('chave', $tipo)->where('grupo', 'externo')->exists()) {
            throw new DomainException('Tipo de documento externo inválido.');
        }

        return DB::transaction(function () use ($user, $p, $unidade, $arquivo, $titulo, $visivel, $tipo) {
            $doc = $this->guardarExterno($p, $arquivo, $titulo, $unidade, $user, $visivel, false, $tipo);
            $this->andamento($p, 'documento_juntado', "Juntado o documento externo {$doc->numeroDocumento()} ({$titulo}).", $user, $unidade, null, $visivel);

            return $doc;
        });
    }

    public function cancelarDocumento(User $user, ProtocoloDocumento $doc, string $motivo): void
    {
        if ($doc->cancelado()) {
            throw new DomainException('O documento já está cancelado.');
        }
        if ($doc->rascunho() && !$doc->assinaturas()->exists()) {
            throw new DomainException('Rascunho não se cancela: exclua-o.');
        }
        $unidade = $doc->unidade ?? $doc->processo->unidadeGeradora;
        $this->exigirAbertoNaUnidade($user, $doc->processo, $unidade);

        $doc->forceFill(['status' => 'cancelado', 'cancelado_motivo' => $motivo, 'cancelado_por' => $user->id, 'cancelado_em' => now()])->save();
        $this->andamento($doc->processo, 'documento_cancelado', "Cancelado o documento {$doc->numeroDocumento()} ({$doc->titulo}). Motivo: {$motivo}", $user, $unidade, null, $doc->visivel_interessado);
    }

    // ------------------------------------------------------------------ tramitação

    public function receber(User $user, ProtocoloProcesso $p, ProtocoloUnidade $unidade): void
    {
        $this->exigirAbertoNaUnidade($user, $p, $unidade);

        $pivot = $p->abertoEm()->whereKey($unidade->id)->first()->pivot;
        if ($pivot->recebido_em) {
            return;
        }

        $p->abertoEm()->updateExistingPivot($unidade->id, ['recebido_por' => $user->id, 'recebido_em' => now()]);
        $this->andamento($p, 'recebimento', "Processo recebido no setor {$unidade->sigla} por {$user->name}.", $user, $unidade);
    }

    /**
     * @param  int[]  $paraIds
     */
    public function enviar(User $user, ProtocoloProcesso $p, ProtocoloUnidade $de, array $paraIds, ?string $despacho, ?int $prazoDias, bool $manterAberto, bool $visivelInteressado): void
    {
        $this->exigirAbertoNaUnidade($user, $p, $de);
        $this->exigirPoderDeTramitar($user, $p, $de);
        if ($p->status === 'sobrestado') {
            throw new DomainException('O processo está sobrestado. Retome-o antes de enviar.');
        }

        $destinos = ProtocoloUnidade::where('ativa', true)->whereIn('id', $paraIds)->whereKeyNot($de->id)->get();
        if ($destinos->isEmpty()) {
            throw new DomainException('Escolha pelo menos um setor de destino diferente do seu.');
        }

        DB::transaction(function () use ($user, $p, $de, $destinos, $despacho, $prazoDias, $manterAberto, $visivelInteressado) {
            foreach ($destinos as $para) {
                $dados = ['enviado_por' => $user->id, 'enviado_em' => now(), 'recebido_por' => null, 'recebido_em' => null,
                    'prazo' => $prazoDias ? now()->addDays($prazoDias)->toDateString() : null];

                $p->abertoEm()->whereKey($para->id)->exists()
                    ? $p->abertoEm()->updateExistingPivot($para->id, $dados)
                    : $p->abertoEm()->attach($para->id, $dados);
                $p->tramitou()->syncWithoutDetaching([$para->id]);

                $this->andamento($p, 'envio', "Enviado de {$de->sigla} para {$para->sigla}"
                    . ($prazoDias ? " com prazo de {$prazoDias} dia(s)" : '') . ($despacho ? ". Despacho: {$despacho}" : '.'), $user, $de, $para, $visivelInteressado);
            }

            if (!$manterAberto) {
                $p->abertoEm()->detach($de->id);
            }
        });
    }

    public function concluirNaUnidade(User $user, ProtocoloProcesso $p, ProtocoloUnidade $unidade, ?string $observacao, bool $visivelInteressado): void
    {
        $this->exigirAbertoNaUnidade($user, $p, $unidade);
        $this->exigirPoderDeTramitar($user, $p, $unidade);
        if ($p->documentos()->where('status', 'rascunho')->where('unidade_id', $unidade->id)->exists()) {
            throw new DomainException('Há rascunhos deste setor sem assinatura. Assine ou exclua antes de concluir.');
        }

        DB::transaction(function () use ($user, $p, $unidade, $observacao, $visivelInteressado) {
            $p->abertoEm()->detach($unidade->id);
            $ultimo = !$p->abertoEm()->exists();

            $this->andamento($p, 'conclusao_unidade', "Concluído no setor {$unidade->sigla}" . ($observacao ? ": {$observacao}" : '.')
                . ($ultimo ? ' Processo concluído.' : ''), $user, $unidade, null, $visivelInteressado || $ultimo);

            if ($ultimo) {
                $p->forceFill(['status' => 'concluido', 'concluido_em' => now(), 'aguardando_interessado' => false])->save();
            }
        });
    }

    public function reabrir(User $user, ProtocoloProcesso $p, ProtocoloUnidade $unidade, string $motivo): void
    {
        if (!$user->unidadesProtocolo()->whereKey($unidade->id)->exists()) {
            throw new DomainException("Você não faz parte do setor {$unidade->sigla}.");
        }
        if (!$p->tramitou()->whereKey($unidade->id)->exists()) {
            throw new DomainException('Só um setor por onde o processo passou pode reabri-lo.');
        }
        if ($p->abertoEm()->whereKey($unidade->id)->exists()) {
            throw new DomainException('O processo já está aberto neste setor.');
        }

        DB::transaction(function () use ($user, $p, $unidade, $motivo) {
            $this->abrirNaUnidade($p, $unidade, $user, recebido: true);
            $p->forceFill(['status' => 'aberto', 'concluido_em' => null])->save();
            $this->andamento($p, 'reabertura', "Processo reaberto no setor {$unidade->sigla}. Motivo: {$motivo}", $user, $unidade, null, true);
        });
    }

    public function sobrestar(User $user, ProtocoloProcesso $p, ProtocoloUnidade $unidade, string $motivo): void
    {
        $this->exigirAbertoNaUnidade($user, $p, $unidade);
        $this->exigirPoderDeTramitar($user, $p, $unidade);
        $p->forceFill(['status' => 'sobrestado', 'motivo_sobrestamento' => $motivo])->save();
        $this->andamento($p, 'sobrestamento', "Processo sobrestado (suspenso). Motivo: {$motivo}", $user, $unidade, null, true);
    }

    public function retomar(User $user, ProtocoloProcesso $p, ProtocoloUnidade $unidade): void
    {
        $this->exigirAbertoNaUnidade($user, $p, $unidade);
        $this->exigirPoderDeTramitar($user, $p, $unidade);
        $p->forceFill(['status' => 'aberto', 'motivo_sobrestamento' => null])->save();
        $this->andamento($p, 'retomada', 'Processo retomado.', $user, $unidade, null, true);
    }

    /** Pede algo ao interessado (diligência): ele responde pela área do associado */
    public function diligencia(User $user, ProtocoloProcesso $p, ProtocoloUnidade $unidade, string $pedido, int $prazoDias): void
    {
        $this->exigirAbertoNaUnidade($user, $p, $unidade);
        $this->exigirPoderDeTramitar($user, $p, $unidade);
        if (!$p->interessado_associado_id) {
            throw new DomainException('O processo não tem um associado interessado para responder pelo sistema.');
        }

        $p->forceFill(['aguardando_interessado' => true, 'prazo_interessado' => now()->addDays($prazoDias)->toDateString()])->save();
        $this->andamento($p, 'diligencia', "Pedido ao interessado (prazo até " . now()->addDays($prazoDias)->format('d/m/Y') . "): {$pedido}", $user, $unidade, null, true);
    }

    public function responderDiligencia(User $user, ProtocoloProcesso $p, string $texto, array $anexos, string $senha): void
    {
        if (!$this->ehInteressado($user, $p)) {
            throw new DomainException('Só o interessado responde a este pedido.');
        }
        if (!$p->aguardando_interessado) {
            throw new DomainException('Não há pedido aguardando a sua resposta neste processo.');
        }
        $this->conferirSenha($user, $senha);
        foreach ($anexos as $a) {
            $this->exigirArquivo($a);
        }

        DB::transaction(function () use ($user, $p, $texto, $anexos) {
            $this->documentoDoInteressado($p, $user, 'Resposta do interessado', $texto, $anexos);
            $p->forceFill(['aguardando_interessado' => false, 'prazo_interessado' => null])->save();
            $this->andamento($p, 'resposta_interessado', "O interessado respondeu ao pedido da ASPRA.", $user, null, null, true);

            // Volta para "não recebido" nos setores onde está aberto, para chamar a atenção na caixa
            foreach ($p->abertoEm as $u) {
                $p->abertoEm()->updateExistingPivot($u->id, ['recebido_em' => null, 'recebido_por' => null]);
            }
        });
    }

    public function credenciar(User $user, ProtocoloProcesso $p, ProtocoloUnidade $unidade, User $alvo): void
    {
        $this->exigirAbertoNaUnidade($user, $p, $unidade);
        $this->exigirMembro($user, $unidade);
        if ($p->nivel_acesso !== 'sigiloso') {
            throw new DomainException('Credencial só se usa em processo sigiloso.');
        }

        $p->credenciados()->syncWithoutDetaching([$alvo->id => ['concedida_por' => $user->id, 'concedida_em' => now()]]);
        $this->andamento($p, 'credencial', "Credencial de acesso concedida a {$alvo->name}.", $user, $unidade);
    }

    public function mudarNivel(User $user, ProtocoloProcesso $p, ProtocoloUnidade $unidade, string $nivel): void
    {
        $this->exigirAbertoNaUnidade($user, $p, $unidade);
        $this->exigirMembro($user, $unidade);
        if (!array_key_exists($nivel, ProtocoloProcesso::NIVEIS)) {
            throw new DomainException('Nível de acesso inválido.');
        }

        $antes = $p->nivelDescricao();
        $p->forceFill(['nivel_acesso' => $nivel])->save();
        if ($nivel === 'sigiloso') {
            $p->credenciados()->syncWithoutDetaching([$user->id => ['concedida_por' => $user->id, 'concedida_em' => now()]]);
        }
        $this->andamento($p, 'nivel_acesso', "Nível de acesso alterado de {$antes} para {$p->nivelDescricao()}.", $user, $unidade);
    }

    // ------------------------------------------------------------------ apoio

    public function andamento(ProtocoloProcesso $p, string $tipo, string $descricao, ?User $user, ?ProtocoloUnidade $unidade = null, ?ProtocoloUnidade $para = null, bool $visivel = false): ProtocoloAndamento
    {
        if ($visivel && $p->interessado_associado_id) {
            $this->avisarInteressado($p, $tipo, $user);
        }

        return ProtocoloAndamento::create([
            'processo_id' => $p->id,
            'tipo' => $tipo,
            'descricao' => $descricao,
            'unidade_id' => $unidade?->id,
            'para_unidade_id' => $para?->id,
            'user_id' => $user?->id,
            'user_nome' => $user?->name,
            'visivel_interessado' => $visivel,
        ]);
    }

    /**
     * Aviso por WhatsApp ao interessado: vai para a fila (EnviarAvisoProtocolo), que entrega ao webhook do n8n.
     * Sem conteúdo do processo na mensagem; vários andamentos seguidos viram um aviso só
     * (espera ESPERA_AVISO_MIN antes de enviar; nesse meio-tempo o aviso pendente é atualizado).
     */
    private function avisarInteressado(ProtocoloProcesso $p, string $tipo, ?User $user): void
    {
        $associado = \App\Models\Associado::withoutGlobalScopes()->with('contato')->find($p->interessado_associado_id);
        if (!$associado) {
            return;
        }

        $link = rtrim((string) config('app.url'), '/') . '/meus-protocolos';
        $mensagem = match (true) {
            $tipo === 'abertura' && $p->aberto_pelo_associado => "ASPRA PM/RN: recebemos o seu requerimento. Protocolo nº {$p->numero}. Acompanhe em {$link}",
            $tipo === 'diligencia' => "ASPRA PM/RN: precisamos de uma informação ou documento seu no protocolo nº {$p->numero}, até "
                . $p->prazo_interessado?->format('d/m/Y') . ". Responda em {$link}",
            $tipo === 'conclusao_unidade' && $p->status === 'concluido' => "ASPRA PM/RN: o protocolo nº {$p->numero} foi concluído. Veja em {$link}",
            default => "ASPRA PM/RN: há novidade no seu protocolo nº {$p->numero}. Veja em {$link}",
        };

        // O próprio associado não recebe aviso do que ele mesmo fez (exceto a confirmação do protocolo)
        if ($user && (int) $user->associado_id === (int) $associado->id && $tipo !== 'abertura') {
            return;
        }

        $pendente = ProtocoloNotificacao::where('processo_id', $p->id)->whereNull('entregue_ao_n8n_em')->first();
        $telefone = app(\App\Services\AutomacaoService::class)->telefone($associado);
        $telefone = $telefone === 'sem telefone' ? null : $telefone;

        if ($pendente) {
            // Diligência e conclusão têm prioridade sobre "há novidade"
            if (!str_contains($pendente->mensagem, 'precisamos') || $tipo === 'diligencia') {
                $pendente->update(['mensagem' => $mensagem, 'telefone' => $telefone]);
            }
            // Agenda de novo: se o envio anterior ainda está na fila, este é ignorado (único por aviso)
            // e aquele leva a mensagem atualizada; se o anterior falhou de vez, este tenta outra vez.
            $this->agendarAviso($pendente);

            return;
        }

        $this->agendarAviso(ProtocoloNotificacao::create(['processo_id' => $p->id, 'associado_id' => $associado->id, 'telefone' => $telefone, 'mensagem' => $mensagem]));
    }

    private function agendarAviso(ProtocoloNotificacao $aviso): void
    {
        if ($aviso->telefone) {
            EnviarAvisoProtocolo::dispatch($aviso->id)->delay($this->quandoAvisar());
        }
    }

    /**
     * Daqui a ESPERA_AVISO_MIN minutos; se cair fora do horário permitido (sem mensagem de madrugada),
     * fica para o início do próximo horário. Horário de Brasília (config app.timezone).
     */
    public function quandoAvisar(): \Carbon\CarbonInterface
    {
        $quando = now()->addMinutes(self::ESPERA_AVISO_MIN);

        if ($quando->hour < self::AVISO_HORA_INICIO) {
            return $quando->copy()->setTime(self::AVISO_HORA_INICIO, 0);
        }
        if ($quando->hour >= self::AVISO_HORA_FIM) {
            return $quando->copy()->addDay()->setTime(self::AVISO_HORA_INICIO, 0);
        }

        return $quando;
    }

    public function caminhoArquivo(ProtocoloDocumento $doc): ?string
    {
        return $doc->arquivo && Storage::disk(self::DISCO)->exists($doc->arquivo) ? $doc->arquivo : null;
    }

    private function novoProcesso(array $dados): ProtocoloProcesso
    {
        $ano = (int) now()->format('Y');
        $seq = (int) ProtocoloProcesso::where('ano', $ano)->lockForUpdate()->max('sequencial') + 1;

        return ProtocoloProcesso::create($dados + [
            'ano' => $ano,
            'sequencial' => $seq,
            'numero' => str_pad((string) $seq, 6, '0', STR_PAD_LEFT) . '/' . $ano,
        ]);
    }

    private function abrirNaUnidade(ProtocoloProcesso $p, ProtocoloUnidade $unidade, ?User $user, bool $recebido): void
    {
        $p->abertoEm()->syncWithoutDetaching([$unidade->id => [
            'enviado_em' => now(),
            'recebido_por' => $recebido ? $user?->id : null,
            'recebido_em' => $recebido ? now() : null,
            'prazo' => $p->tipo?->prazo_dias ? now()->addDays($p->tipo->prazo_dias)->toDateString() : null,
        ]]);
        $p->tramitou()->syncWithoutDetaching([$unidade->id]);
    }

    private function documentoDoInteressado(ProtocoloProcesso $p, User $user, string $titulo, string $texto, array $anexos): void
    {
        $doc = $p->documentos()->create([
            'ordem' => $this->proximaOrdem($p),
            'especie' => 'requerimento',
            'titulo' => $titulo,
            'conteudo' => $texto,
            'autor_id' => $user->id,
            'enviado_pelo_interessado' => true,
            'visivel_interessado' => true,
            'status' => 'assinado',
            'finalizado_em' => now(),
            'hash' => hash('sha256', $texto),
        ]);
        $doc->assinaturas()->create([
            'user_id' => $user->id, 'nome' => $user->name, 'cargo' => 'Interessado', 'codigo' => $this->novoCodigo(),
            'hash' => $doc->hash, 'ip' => request()?->ip(), 'assinado_em' => now(),
        ]);

        foreach ($anexos as $a) {
            $this->guardarExterno($p, $a, 'Anexo: ' . mb_substr($a->getClientOriginalName(), 0, 150), null, $user, true, true);
        }
    }

    private function guardarExterno(ProtocoloProcesso $p, UploadedFile $arquivo, string $titulo, ?ProtocoloUnidade $unidade, User $user, bool $visivel, bool $doInteressado, ?string $tipo = null): ProtocoloDocumento
    {
        $conteudo = $arquivo->get();
        $mime = $this->tipoReal($arquivo);
        $ext = $mime === 'application/pdf' ? 'pdf' : ($mime === 'image/png' ? 'png' : 'jpg');
        $caminho = "protocolo/{$p->ano}/{$p->id}/" . Str::uuid() . ".{$ext}";
        Storage::disk(self::DISCO)->put($caminho, $conteudo);

        return $p->documentos()->create([
            'ordem' => $this->proximaOrdem($p),
            'especie' => $tipo ?: 'externo',
            'titulo' => $titulo,
            'arquivo' => $caminho,
            'arquivo_nome' => mb_substr($arquivo->getClientOriginalName(), 0, 200),
            'arquivo_mime' => $mime,
            'hash' => hash('sha256', $conteudo),
            'unidade_id' => $unidade?->id,
            'autor_id' => $user->id,
            'enviado_pelo_interessado' => $doInteressado,
            'visivel_interessado' => $visivel,
            'status' => 'juntado',
            'finalizado_em' => now(),
        ]);
    }

    private function exigirArquivo(UploadedFile $arquivo): void
    {
        if (!in_array($this->tipoReal($arquivo), self::ARQUIVOS_ACEITOS, true)) {
            throw new DomainException("O arquivo {$arquivo->getClientOriginalName()} precisa ser PDF, JPG ou PNG.");
        }
        if ($arquivo->getSize() > self::TAMANHO_MAX_MB * 1024 * 1024) {
            throw new DomainException("O arquivo {$arquivo->getClientOriginalName()} passa de " . self::TAMANHO_MAX_MB . ' MB.');
        }
    }

    /** Tipo pelo conteúdo do arquivo, não pela extensão nem pelo que o navegador informa */
    private function tipoReal(UploadedFile $arquivo): string
    {
        return (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer((string) $arquivo->get());
    }

    private function proximaOrdem(ProtocoloProcesso $p): int
    {
        return (int) ProtocoloDocumento::where('processo_id', $p->id)->max('ordem') + 1;
    }

    private function conferirSenha(User $user, string $senha): void
    {
        if (!Hash::check($senha, $user->password)) {
            throw new DomainException('Senha incorreta.');
        }
    }

    private function novoCodigo(): string
    {
        do {
            $codigo = strtoupper(Str::random(4) . '-' . Str::random(4) . '-' . Str::random(4));
            $codigo = strtr($codigo, ['0' => 'X', 'O' => 'Y', '1' => 'Z', 'I' => 'W', 'L' => 'K']);
        } while (ProtocoloDocumentoAssinatura::where('codigo', $codigo)->exists());

        return $codigo;
    }
}
