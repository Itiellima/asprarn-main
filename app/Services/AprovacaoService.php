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
 * Ações sensíveis que dependem da autorização do presidente ("senha master").
 *
 * Regra: se existe presidente cadastrado e quem pede não é o presidente, a ação vira
 * um pedido pendente; o presidente autoriza (confirmando a própria senha) e só então
 * a ação é executada. Se quem pede é o presidente, executa na hora.
 * Enquanto não houver presidente cadastrado, o sistema funciona como antes.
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

    public function precisaAutorizacao(User $ator): bool
    {
        return !$ator->autorizaSozinho() && $this->existePresidente();
    }

    /**
     * Executa a ação ou cria o pedido de autorização.
     * Devolve a mensagem para mostrar ao usuário.
     */
    public function executarOuSolicitar(string $tipo, User $ator, array $dados, string $descricao, ?string $justificativa = null): string
    {
        $alvo = $this->alvo($tipo, $dados);

        if (!$this->precisaAutorizacao($ator)) {
            $this->executar($tipo, $dados, $ator);

            return 'Feito: ' . $descricao . '.';
        }

        $jaPendente = Aprovacao::pendentes()
            ->where('tipo', $tipo)
            ->where('alvo_tipo', $alvo[0])
            ->where('alvo_id', $alvo[1])
            ->exists();

        if ($jaPendente) {
            throw new AprovacaoException('Já existe um pedido aguardando o presidente para este mesmo registro.');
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

        return 'Pedido enviado ao presidente para autorização: ' . $descricao . '.';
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
        $this->decidir($aprovacao, Aprovacao::RECUSADA, $presidente, $motivo);

        $this->auditoria->registrar('aprovacao_recusada', [
            'recurso_tipo' => 'Aprovacao',
            'recurso_id' => $aprovacao->id,
            'recurso_descricao' => $aprovacao->descricao,
            'depois' => ['motivo' => $motivo],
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
            default => throw new AprovacaoException('Tipo de pedido desconhecido.'),
        };
    }

    /** Regras de cada ação. Lança AprovacaoException com a mensagem para o usuário. */
    private function validar(string $tipo, array $dados, User $ator): void
    {
        switch ($tipo) {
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
                break;

            case 'usuario_regional':
                $this->usuario($dados);
                if (($dados['regional_id'] ?? null) !== null && !Regional::whereKey($dados['regional_id'])->exists()) {
                    throw new AprovacaoException('Regional não encontrada.');
                }
                break;

            case 'usuario_conselho_cargo':
                // Revalidado na execução: entre o pedido e a autorização a situação pode ter mudado
                $user = $this->usuario($dados);
                $cargo = $dados['conselho_cargo'] ?? null;

                if ($cargo !== null && !array_key_exists($cargo, User::CARGOS_CONSELHO)) {
                    throw new AprovacaoException('Cargo inválido.');
                }

                if (!$user->hasRole('conselho_fiscal')) {
                    throw new AprovacaoException('Dê primeiro o perfil conselho_fiscal a este usuário.');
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

        // Troca de perfil não passa pelos eventos do model: registra aqui
        $this->auditoria->registrar('perfis_alterados', [
            'recurso_tipo' => 'User',
            'recurso_id' => $user->id,
            'recurso_descricao' => $user->descricaoAuditoria(),
            'antes' => ['perfis' => implode(', ', $antes) ?: '(nenhum)'],
            'depois' => ['perfis' => implode(', ', $depois) ?: '(nenhum)'],
        ], $ator);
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
        if (!$presidente->autorizaSozinho()) {
            throw new AprovacaoException('Somente o Presidente Executivo ou o Presidente do Conselho Deliberativo podem decidir os pedidos de autorização.');
        }

        if (!$aprovacao->pendente()) {
            throw new AprovacaoException('Este pedido já foi decidido.');
        }
    }

    private function alvo(string $tipo, array $dados): array
    {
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
