<?php

namespace App\Services;

use App\Exceptions\AprovacaoException;
use App\Models\Aprovacao;
use App\Models\Associado;
use App\Models\Regional;
use App\Models\User;
use App\Services\MovimentacaoAssociadoService;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Ações sensíveis que dependem de autorização ("senha master").
 *
 * Quem autoriza:
 * - em geral, o Presidente Executivo ou o Presidente do Conselho Deliberativo, ou quem um deles
 *   delegou para aquele tipo de pedido (AprovacaoDelegacao);
 * - o cargo no Conselho Fiscal: o Presidente do Conselho Fiscal e, na falta dele,
 *   o Presidente do Conselho Deliberativo (decisão do presidente em 24/12/2026).
 *
 * Se quem pede pode autorizar aquele tipo, executa na hora; senão vira pedido pendente,
 * decidido com a confirmação da senha. Sem ninguém que possa autorizar, executa direto (como antes).
 *
 * As mesmas funções executam a ação nos dois caminhos, então as regras são as mesmas.
 */
class AprovacaoService
{
    public function __construct(private AuditoriaService $auditoria)
    {
    }

    public function existePresidente(): bool
    {
        return User::role(User::AUTORIZADORES)->exists();
    }

    /** Presidente do Conselho Fiscal (cargo no CF), se houver */
    public function presidenteConselhoFiscal(): ?User
    {
        return User::role('conselho_fiscal')->where('conselho_cargo', 'presidente')->first();
    }

    /** Quem pode decidir um pedido deste tipo */
    public function podeDecidir(User $user, string $tipo): bool
    {
        if ($tipo === 'usuario_conselho_cargo') {
            $presidenteCf = $this->presidenteConselhoFiscal();

            return $presidenteCf
                ? $user->is($presidenteCf)
                : $user->hasRole('presidente_deliberativo');
        }

        return $user->autorizaSozinho()
            || \App\Models\AprovacaoDelegacao::ativas()->where('user_id', $user->id)->where('tipo', $tipo)->exists();
    }

    /** Existe alguém que possa autorizar este tipo? (sem ninguém, executa direto, como antes) */
    public function existeAutorizador(string $tipo): bool
    {
        if ($tipo === 'usuario_conselho_cargo') {
            return $this->presidenteConselhoFiscal() !== null || User::role('presidente_deliberativo')->exists();
        }

        return $this->existePresidente();
    }

    public function precisaAutorizacao(User $ator, string $tipo = ''): bool
    {
        return !$this->podeDecidir($ator, $tipo) && $this->existeAutorizador($tipo);
    }

    /** Tipos de pedido que este usuário pode decidir */
    public function tiposQueDecide(User $user): array
    {
        return array_values(array_filter(array_keys(Aprovacao::TIPOS), fn ($t) => $this->podeDecidir($user, $t)));
    }

    /** Quem autoriza este tipo, para a mensagem ao usuário */
    public function quemAutoriza(string $tipo): string
    {
        return $tipo === 'usuario_conselho_cargo'
            ? ($this->presidenteConselhoFiscal() ? 'ao Presidente do Conselho Fiscal' : 'ao Presidente do Conselho Deliberativo')
            : 'ao presidente';
    }

    /**
     * Executa a ação ou cria o pedido de autorização.
     * Devolve a mensagem para mostrar ao usuário.
     */
    public function executarOuSolicitar(string $tipo, User $ator, array $dados, string $descricao, ?string $justificativa = null): string
    {
        $alvo = $this->alvo($tipo, $dados);

        if (!$this->precisaAutorizacao($ator, $tipo)) {
            $this->executar($tipo, $dados, $ator);

            return 'Feito: ' . $descricao . '.';
        }

        $jaPendente = Aprovacao::pendentes()
            ->where('tipo', $tipo)
            ->where('alvo_tipo', $alvo[0])
            ->where('alvo_id', $alvo[1])
            ->exists();

        if ($jaPendente) {
            throw new AprovacaoException('Já existe um pedido aguardando autorização para este mesmo registro.');
        }

        // Confere as regras antes de pedir: não faz sentido o presidente autorizar algo impossível
        $this->validar($tipo, $dados, $ator);

        $aprovacao = Aprovacao::create([
            'tipo' => $tipo,
            'alvo_tipo' => $alvo[0],
            'alvo_id' => $alvo[1],
            'descricao' => $descricao,
            'dados' => $dados,
            'solicitado_por' => $ator->id,
            'justificativa' => $justificativa,
        ]);

        $this->auditoria->registrar('aprovacao_solicitada', [
            'recurso_tipo' => 'Aprovacao',
            'recurso_id' => $aprovacao->id,
            'recurso_descricao' => $descricao,
        ], $ator);

        return 'Pedido enviado ' . $this->quemAutoriza($tipo) . ' para autorização: ' . $descricao . '.';
    }

    public function aprovar(Aprovacao $aprovacao, User $presidente, ?string $motivo = null): void
    {
        $this->exigirPresidentePendente($aprovacao, $presidente);

        try {
            DB::transaction(function () use ($aprovacao, $presidente, $motivo) {
                $this->executar($aprovacao->tipo, $aprovacao->dados ?? [], $presidente);
                $this->decidir($aprovacao, Aprovacao::APROVADA, $presidente, $motivo);
            });
        } catch (AprovacaoException $e) {
            // A situação mudou desde o pedido (ex.: o usuário já não existe): registra e avisa
            $this->decidir($aprovacao, Aprovacao::FALHOU, $presidente, $motivo, $e->getMessage());
            throw $e;
        }

        $this->auditoria->registrar('aprovacao_aprovada', [
            'recurso_tipo' => 'Aprovacao',
            'recurso_id' => $aprovacao->id,
            'recurso_descricao' => $aprovacao->descricao,
        ], $presidente);
    }

    public function recusar(Aprovacao $aprovacao, User $presidente, string $motivo): void
    {
        $this->exigirPresidentePendente($aprovacao, $presidente);
        DB::transaction(function () use ($aprovacao, $presidente, $motivo) {
            $this->decidir($aprovacao, Aprovacao::RECUSADA, $presidente, $motivo);
            if ($aprovacao->tipo === 'associado_filiacao') {
                \App\Models\PedidoFiliacao::whereKey($aprovacao->dados['pedido_id'] ?? 0)->update(['status' => \App\Models\PedidoFiliacao::RECUSADO]);
            }
        });

        $this->auditoria->registrar('aprovacao_recusada', [
            'recurso_tipo' => 'Aprovacao',
            'recurso_id' => $aprovacao->id,
            'recurso_descricao' => $aprovacao->descricao,
            'depois' => ['motivo' => $motivo],
        ], $presidente);
    }

    /**
     * Define quais tipos de pedido um usuário pode autorizar no lugar do presidente.
     * Só o Presidente Executivo ou o Presidente do Conselho Deliberativo delegam. Fica na auditoria.
     */
    public function delegar(User $presidente, User $user, array $tipos, ?string $observacao = null): void
    {
        if (!$presidente->autorizaSozinho()) {
            throw new AprovacaoException('Só o Presidente Executivo ou o Presidente do Conselho Deliberativo delegam autorizações.');
        }
        if ($user->autorizaSozinho()) {
            throw new AprovacaoException('Este usuário já é presidente e autoriza sem delegação.');
        }

        $validos = array_keys(\App\Models\AprovacaoDelegacao::tiposDelegaveis());
        $tipos = array_values(array_intersect($tipos, $validos));

        DB::transaction(function () use ($presidente, $user, $tipos, $observacao, &$antes) {
            $atuais = \App\Models\AprovacaoDelegacao::ativas()->where('user_id', $user->id)->get();
            $antes = $atuais->pluck('tipo')->all();

            foreach ($atuais as $d) {
                if (!in_array($d->tipo, $tipos, true)) {
                    $d->forceFill(['revogada_em' => now(), 'revogada_por' => $presidente->id])->save();
                }
            }
            foreach (array_diff($tipos, $antes) as $tipo) {
                \App\Models\AprovacaoDelegacao::create(['user_id' => $user->id, 'tipo' => $tipo, 'concedida_por' => $presidente->id, 'observacao' => $observacao]);
            }
        });

        $this->auditoria->registrar('delegacao_alterada', [
            'recurso_tipo' => 'User',
            'recurso_id' => $user->id,
            'recurso_descricao' => 'Autorizações delegadas a ' . $user->name,
            'antes' => ['tipos' => $antes],
            'depois' => ['tipos' => $tipos],
        ], $presidente);
    }

    /** Quem pediu pode desistir enquanto estiver pendente */
    public function cancelar(Aprovacao $aprovacao, User $usuario): void
    {
        if (!$aprovacao->pendente()) {
            throw new AprovacaoException('Este pedido já foi decidido.');
        }

        if ($aprovacao->solicitado_por !== $usuario->id) {
            throw new AprovacaoException('Só quem fez o pedido pode cancelá-lo.');
        }

        $aprovacao->forceFill(['status' => Aprovacao::CANCELADA])->save();
    }

    // ------------------------------------------------------------------ execução

    private function executar(string $tipo, array $dados, User $ator): void
    {
        $this->validar($tipo, $dados, $ator);

        match ($tipo) {
            'usuario_perfis' => $this->alterarPerfis($dados, $ator),
            'usuario_regional' => $this->alterarRegional($dados),
            'usuario_conselho_cargo' => $this->usuario($dados)->forceFill(['conselho_cargo' => $dados['conselho_cargo'] ?? null])->save(),
            'usuario_exclusao' => $this->usuario($dados)->delete(),
            'associado_exclusao' => $this->apagarAssociado($dados),
            'associado_desfiliacao' => app(MovimentacaoAssociadoService::class)->desfiliar(
                $this->associado($dados),
                $dados['data'],
                $dados['motivo'],
                $dados['observacao'] ?? null,
                $ator
            ),
            'associado_filiacao' => $this->autorizarFiliacao($dados),
            'associado_refiliacao' => app(MovimentacaoAssociadoService::class)->refiliar(
                $this->associado($dados),
                $dados['data'],
                $dados['observacao'] ?? null,
                $ator
            ),
            default => throw new AprovacaoException('Tipo de pedido desconhecido.'),
        };
    }

    /**
     * Pedido de filiação feito no site: não há quem pediu dentro do sistema (é o próprio militar),
     * então vai direto para a lista de autorizações do presidente e de quem ele delegou.
     */
    public function registrarPedidoFiliacao(\App\Models\PedidoFiliacao $pedido): Aprovacao
    {
        $aprovacao = Aprovacao::create([
            'tipo' => 'associado_filiacao',
            'alvo_tipo' => 'PedidoFiliacao',
            'alvo_id' => $pedido->id,
            'descricao' => "Filiação de {$pedido->nome} (CPF {$pedido->cpf}) pelo site",
            'dados' => ['pedido_id' => $pedido->id],
            'solicitado_por' => null,
            'justificativa' => 'Cadastro feito pelo próprio militar em "Quero me associar".',
        ]);

        $this->auditoria->registrar('aprovacao_solicitada', [
            'recurso_tipo' => 'Aprovacao', 'recurso_id' => $aprovacao->id, 'recurso_descricao' => $aprovacao->descricao,
        ], null, false);

        return $aprovacao;
    }

    /** Autorizado: o associado e o login nascem agora, com os dados do formulário (e o e-mail de boas-vindas) */
    private function autorizarFiliacao(array $dados): void
    {
        $pedido = \App\Models\PedidoFiliacao::findOrFail($dados['pedido_id']);
        $associado = app(\App\Services\Associado\CadastroAssociadoService::class)->criar($pedido->dados, $pedido->foto_path, null);
        $pedido->forceFill(['status' => \App\Models\PedidoFiliacao::AUTORIZADO, 'associado_id' => $associado->id])->save();
    }

    /** Regras de cada ação. Lança AprovacaoException com a mensagem para o usuário. */
    private function validar(string $tipo, array $dados, User $ator): void
    {
        switch ($tipo) {
            case 'associado_filiacao':
                $pedido = \App\Models\PedidoFiliacao::find($dados['pedido_id'] ?? 0);
                if (!$pedido || $pedido->status !== \App\Models\PedidoFiliacao::PENDENTE) {
                    throw new AprovacaoException('Este pedido de filiação não está mais pendente.');
                }
                $cpf = preg_replace('/\D/', '', $pedido->cpf);
                if (Associado::withoutGlobalScopes()->whereIn('cpf', [$pedido->cpf, $cpf])->exists()) {
                    throw new AprovacaoException('Já existe associado com este CPF. Recuse o pedido e confira o cadastro existente.');
                }
                if (User::where('email', $pedido->email)->exists()) {
                    throw new AprovacaoException('Já existe usuário com este e-mail. Recuse o pedido e confira o cadastro existente.');
                }
                break;

            case 'usuario_perfis':
                $user = $this->usuario($dados);
                $novos = $dados['roles'] ?? [];

                if ($user->hasRole('admin') && !in_array('admin', $novos, true) && $this->ehUltimo($user, 'admin')) {
                    throw new AprovacaoException('Este é o único administrador do sistema e não pode perder o perfil.');
                }

                if ($user->hasRole('presidente') && !in_array('presidente', $novos, true) && $user->is($ator)) {
                    throw new AprovacaoException('O presidente não pode retirar o próprio perfil de presidente.');
                }

                if ($user->is($ator) && $user->hasRole('admin') && !in_array('admin', $novos, true)) {
                    throw new AprovacaoException('Você não pode remover o seu próprio perfil de administrador.');
                }

                if (in_array('coordenador_juridico', $novos, true) && !in_array('advogado', $novos, true)) {
                    throw new AprovacaoException('Coordenador(a) Jurídico(a) precisa ter também o perfil de Advogado (com a OAB).');
                }

                if (in_array('conselho_fiscal', $novos, true) && !$this->ehSede($user->regional_id)) {
                    throw new AprovacaoException('O Conselho Fiscal é só da sede estadual: este usuário está ligado a uma regional.');
                }
                break;

            case 'usuario_regional':
                $user = $this->usuario($dados);
                if (($dados['regional_id'] ?? null) !== null && !Regional::whereKey($dados['regional_id'])->exists()) {
                    throw new AprovacaoException('Regional não encontrada.');
                }
                if ($user->hasRole('conselho_fiscal') && !$this->ehSede($dados['regional_id'] ?? null)) {
                    throw new AprovacaoException('O Conselho Fiscal é só da sede estadual: tire o perfil conselho_fiscal antes de ligar o usuário a uma regional.');
                }
                break;

            case 'usuario_conselho_cargo':
                // Revalidado na execução: entre o pedido e a autorização a situação pode ter mudado
                $user = $this->usuario($dados);
                $cargo = $dados['conselho_cargo'] ?? null;

                if ($cargo !== null && !array_key_exists($cargo, \App\Support\Opcoes::de('cargo_conselho'))) {
                    throw new AprovacaoException('Cargo inválido.');
                }

                if (!$user->hasRole('conselho_fiscal')) {
                    throw new AprovacaoException('Dê primeiro o perfil conselho_fiscal a este usuário.');
                }

                if ($cargo !== null && !$this->ehSede($user->regional_id)) {
                    throw new AprovacaoException('O Conselho Fiscal é só da sede estadual: este usuário está ligado a uma regional.');
                }

                if ($cargo === 'presidente' && User::where('conselho_cargo', 'presidente')->whereKeyNot($user->id)->exists()) {
                    throw new AprovacaoException('Já existe um presidente do Conselho Fiscal. Mude o cargo dele antes.');
                }
                break;

            case 'usuario_exclusao':
                $user = $this->usuario($dados);

                if ($user->is($ator)) {
                    throw new AprovacaoException('Você não pode apagar a sua própria conta por aqui.');
                }

                if ($this->ehUltimo($user, 'admin')) {
                    throw new AprovacaoException('Este é o único administrador do sistema e não pode ser apagado.');
                }

                if ($this->ehUltimo($user, 'presidente')) {
                    throw new AprovacaoException('Este é o único presidente cadastrado e não pode ser apagado.');
                }
                break;

            case 'associado_desfiliacao':
                $associado = $this->associado($dados);

                if (app(MovimentacaoAssociadoService::class)->estaDesfiliado($associado)) {
                    throw new AprovacaoException('Este associado já está desfiliado.');
                }

                if (empty($dados['data']) || empty($dados['motivo'])) {
                    throw new AprovacaoException('Informe a data e o motivo da desfiliação.');
                }
                break;

            case 'associado_refiliacao':
                $associado = $this->associado($dados);

                if (!app(MovimentacaoAssociadoService::class)->estaDesfiliado($associado)) {
                    throw new AprovacaoException('Este associado não está desfiliado.');
                }

                if (empty($dados['data'])) {
                    throw new AprovacaoException('Informe a data da refiliação.');
                }
                break;

            case 'associado_exclusao':
                $associado = $this->associado($dados);

                if ($associado->pagamentos()->exists()) {
                    throw new AprovacaoException('Não é possível apagar o associado, pois ele possui pagamentos vinculados.');
                }
                break;
        }
    }

    private function alterarPerfis(array $dados, User $ator): void
    {
        $user = $this->usuario($dados);
        $antes = $user->getRoleNames()->sort()->values()->all();
        $depois = collect($dados['roles'] ?? [])->sort()->values()->all();

        $user->syncRoles($depois);
        $this->acertarSetores($user, $antes, $depois, $ator);

        // Troca de perfil não passa pelos eventos do model: registra aqui
        $this->auditoria->registrar('perfis_alterados', [
            'recurso_tipo' => 'User',
            'recurso_id' => $user->id,
            'recurso_descricao' => $user->descricaoAuditoria(),
            'antes' => ['perfis' => implode(', ', $antes) ?: '(nenhum)'],
            'depois' => ['perfis' => implode(', ', $depois) ?: '(nenhum)'],
        ], $ator);
    }

    /**
     * Quem tira o perfil "membro de setor" de uma conta tira também os setores dela; senão, no próximo login
     * (ou na conferência diária dos cargos), o sistema via a conta num setor e marcava o perfil de novo.
     * Se o setor vinha do cargo na Diretoria, a conta passa a "cargo na outra conta" (o cargo não volta a dar
     * setor a ela). Marcar o perfil de novo desfaz isso e confere os setores do cargo.
     */
    private function acertarSetores(User $user, array $antes, array $depois, User $ator): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('protocolo_unidade_user')) {
            return;
        }
        $temColuna = \Illuminate\Support\Facades\Schema::hasColumn('users', 'cargo_em_outra_conta');
        if (in_array('membro_setor', $antes, true) && !in_array('membro_setor', $depois, true)) {
            $vinculos = \Illuminate\Support\Facades\DB::table('protocolo_unidade_user')->where('user_id', $user->id);
            $siglas = \App\Models\ProtocoloUnidade::whereIn('id', (clone $vinculos)->pluck('unidade_id'))->pluck('sigla')->join(', ');
            $porCargo = \Illuminate\Support\Facades\Schema::hasColumn('protocolo_unidade_user', 'por_cargo') && (clone $vinculos)->where('por_cargo', true)->exists();
            $vinculos->delete();
            if ($porCargo && $temColuna && $user->associado_id) {
                $user->forceFill(['cargo_em_outra_conta' => true])->save();
            }
            if ($siglas) {
                $this->auditoria->registrar('setor_removido', ['recurso_tipo' => 'User', 'recurso_id' => $user->id,
                    'recurso_descricao' => "{$user->name} retirado dos setores {$siglas}: perfil \"membro de setor\" desmarcado" . ($porCargo ? ' (o cargo não volta a dar setor a esta conta)' : '')], $ator);
            }
        } elseif (!in_array('membro_setor', $antes, true) && in_array('membro_setor', $depois, true) && $temColuna && $user->cargo_em_outra_conta) {
            $user->forceFill(['cargo_em_outra_conta' => false])->save();
            app(\App\Services\Protocolo\SetoresPorCargoService::class)->sincronizar($user->fresh());
        }
    }

    private function alterarRegional(array $dados): void
    {
        $user = $this->usuario($dados);
        $user->forceFill(['regional_id' => $dados['regional_id'] ?? null])->save();
    }

    private function apagarAssociado(array $dados): void
    {
        // O model apaga pastas, documentos e o usuário vinculado
        $this->associado($dados)->delete();
    }

    // ------------------------------------------------------------------ apoio

    private function decidir(Aprovacao $aprovacao, string $status, User $presidente, ?string $motivo, ?string $erro = null): void
    {
        $aprovacao->forceFill([
            'status' => $status,
            'decidido_por' => $presidente->id,
            'decidido_em' => now(),
            'motivo_decisao' => $motivo,
            'erro' => $erro,
        ])->save();
    }

    private function exigirPresidentePendente(Aprovacao $aprovacao, User $presidente): void
    {
        if (!$this->podeDecidir($presidente, $aprovacao->tipo)) {
            throw new AprovacaoException($aprovacao->tipo === 'usuario_conselho_cargo'
                ? 'Este pedido é decidido pelo Presidente do Conselho Fiscal (na falta dele, pelo Presidente do Conselho Deliberativo).'
                : 'Você não tem autorização para decidir este tipo de pedido.');
        }

        if ((int) $aprovacao->solicitado_por === (int) $presidente->id) {
            throw new AprovacaoException('Quem fez o pedido não pode autorizá-lo.');
        }

        if (!$aprovacao->pendente()) {
            throw new AprovacaoException('Este pedido já foi decidido.');
        }
    }

    /** Sem regional ou ligado à regional matriz (sede estadual) */
    private function ehSede($regionalId): bool
    {
        return $regionalId === null || (bool) Regional::whereKey($regionalId)->value('matriz');
    }

    private function alvo(string $tipo, array $dados): array
    {
        if ($tipo === 'associado_filiacao') {
            return ['PedidoFiliacao', $dados['pedido_id'] ?? null];
        }

        return str_starts_with($tipo, 'associado_')
            ? ['Associado', $dados['associado_id'] ?? null]
            : ['User', $dados['user_id'] ?? null];
    }

    private function usuario(array $dados): User
    {
        $user = User::find($dados['user_id'] ?? null);

        if (!$user) {
            throw new AprovacaoException('O usuário deste pedido não existe mais.');
        }

        return $user;
    }

    private function associado(array $dados): Associado
    {
        $associado = Associado::withoutGlobalScope('regional')->find($dados['associado_id'] ?? null);

        if (!$associado) {
            throw new AprovacaoException('O associado deste pedido não existe mais.');
        }

        return $associado;
    }

    private function ehUltimo(User $user, string $perfil): bool
    {
        return $user->hasRole($perfil) && User::role($perfil)->count() === 1;
    }
}
