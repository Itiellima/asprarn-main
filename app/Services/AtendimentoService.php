<?php

namespace App\Services;

use App\Exceptions\AtendimentoException;
use App\Models\Atendimento;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Regras dos atendimentos com advogado: marcar, remarcar, cancelar e fechar.
 *
 * Conflito: o mesmo advogado com outro atendimento aberto a menos de 30 min do horário pedido.
 * Não bloqueia de vez: quem marca vê o conflito e pode confirmar ("marcar mesmo assim").
 */
class AtendimentoService
{
    /** Atendimentos abertos do advogado que se sobrepõem a um atendimento de 30 min nesse horário */
    public function conflitos(int $advogadoId, CarbonInterface $dataHora, ?int $ignorarId = null): Collection
    {
        $duracao = Atendimento::DURACAO_MINUTOS;

        return Atendimento::abertos()
            ->with('associado:id,nome')
            ->where('advogado_id', $advogadoId)
            ->where('data_hora', '>', $dataHora->copy()->subMinutes($duracao))
            ->where('data_hora', '<', $dataHora->copy()->addMinutes($duracao))
            ->when($ignorarId, fn ($q) => $q->whereKeyNot($ignorarId))
            ->orderBy('data_hora')
            ->get();
    }

    public function marcar(array $dados, User $usuario, bool $confirmarConflito = false): Atendimento
    {
        $dataHora = Carbon::parse($dados['data_hora']);
        $this->conferirConflito((int) $dados['advogado_id'], $dataHora, null, $confirmarConflito);

        $atendimento = new Atendimento($dados);
        $atendimento->status = Atendimento::ABERTO;
        $atendimento->criado_por = $usuario->id;
        $atendimento->save();

        return $atendimento;
    }

    /** Nova data/hora e, se quiser, outro advogado. Fica registrado no histórico de remarcações. */
    public function remarcar(Atendimento $atendimento, int $advogadoId, string $dataHora, User $usuario, bool $confirmarConflito = false): void
    {
        $this->exigirAberto($atendimento, 'remarcado');

        $nova = Carbon::parse($dataHora);

        if ($nova->equalTo($atendimento->data_hora) && $advogadoId === $atendimento->advogado_id) {
            throw new AtendimentoException('Informe uma data, hora ou advogado diferente do atual.');
        }

        $this->conferirConflito($advogadoId, $nova, $atendimento->id, $confirmarConflito);

        DB::transaction(function () use ($atendimento, $advogadoId, $nova, $usuario) {
            $atendimento->remarcacoes()->create([
                'data_hora_anterior' => $atendimento->data_hora,
                'data_hora_nova' => $nova,
                'advogado_anterior_id' => $atendimento->advogado_id,
                'advogado_novo_id' => $advogadoId,
                'user_id' => $usuario->id,
            ]);

            $atendimento->update(['data_hora' => $nova, 'advogado_id' => $advogadoId]);
        });
    }

    public function cancelar(Atendimento $atendimento, string $motivo, User $usuario): void
    {
        $this->exigirAberto($atendimento, 'cancelado');

        $this->fechar($atendimento, Atendimento::CANCELADO, $usuario, ['motivo_cancelamento' => $motivo]);
    }

    public function concluir(Atendimento $atendimento, ?string $resumo, User $usuario): void
    {
        $this->exigirPodeFechar($atendimento);

        $this->fechar($atendimento, Atendimento::CONCLUIDO, $usuario, ['resumo' => $resumo]);
    }

    public function faltou(Atendimento $atendimento, User $usuario): void
    {
        $this->exigirPodeFechar($atendimento);

        $this->fechar($atendimento, Atendimento::FALTOU, $usuario);
    }

    private function fechar(Atendimento $atendimento, string $status, User $usuario, array $extras = []): void
    {
        // Atualização condicional: se duas pessoas fecharem ao mesmo tempo, só a primeira vale
        $alterou = Atendimento::whereKey($atendimento->id)
            ->where('status', Atendimento::ABERTO)
            ->update(array_merge($extras, [
                'status' => $status,
                'fechado_por' => $usuario->id,
                'fechado_em' => now(),
                'updated_at' => now(),
            ]));

        if ($alterou !== 1) {
            throw new AtendimentoException('Este atendimento já foi encerrado.');
        }

        $atendimento->refresh();
    }

    private function conferirConflito(int $advogadoId, CarbonInterface $dataHora, ?int $ignorarId, bool $confirmado): void
    {
        if ($confirmado) {
            return;
        }

        $conflitos = $this->conflitos($advogadoId, $dataHora, $ignorarId);

        if ($conflitos->isNotEmpty()) {
            throw new AtendimentoException(
                'Este advogado já tem atendimento a menos de ' . Atendimento::DURACAO_MINUTOS . ' minutos desse horário.',
                $conflitos
            );
        }
    }

    private function exigirAberto(Atendimento $atendimento, string $acao): void
    {
        if (!$atendimento->aberto()) {
            throw new AtendimentoException("Só atendimento aberto pode ser {$acao}.");
        }
    }

    private function exigirPodeFechar(Atendimento $atendimento): void
    {
        $this->exigirAberto($atendimento, 'encerrado');

        if (!$atendimento->podeFechar()) {
            throw new AtendimentoException('Só é possível registrar concluído ou faltou a partir do horário marcado.');
        }
    }
}
