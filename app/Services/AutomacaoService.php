<?php

namespace App\Services;

use App\Models\Associado;
use App\Models\Automacao;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Regras das automações disparadas pelo n8n (/api/automacoes/executar e /test).
 *
 * Um lugar só para decidir QUAIS automações rodam hoje e PARA QUEM. O envio real e a
 * simulação usam as mesmas regras; a única diferença é que a simulação não grava a execução.
 */
class AutomacaoService
{
    /**
     * Automações que devem rodar hoje, cada uma com os associados destinatários.
     *
     * @return Collection<int, array{automacao: Automacao, associados: Collection}>
     */
    public function paraHoje(): Collection
    {
        $hoje = now()->toDateString();

        return Automacao::where('ativo', true)->get()
            ->filter(fn (Automacao $automacao) => $this->deveExecutar($automacao, $hoje))
            ->map(fn (Automacao $automacao) => [
                'automacao' => $automacao,
                'associados' => $this->destinatarios($automacao),
            ])
            // Sem ninguém para receber, não conta como execução
            ->filter(fn (array $item) => $item['associados']->isNotEmpty())
            ->values();
    }

    /** Grava que a automação rodou hoje (só no envio real) */
    public function marcarExecutada(Automacao $automacao): void
    {
        $automacao->ultima_execucao = now()->toDateString();
        $automacao->save();
    }

    /** Telefone para o envio: celular do contato, ou o aviso "sem telefone" */
    public function telefone(Associado $associado): string
    {
        return optional($associado->contato)->tel_celular
            ?? $associado->telefone
            ?? 'sem telefone';
    }

    private function deveExecutar(Automacao $automacao, string $hoje): bool
    {
        // No máximo uma vez por dia
        if ($automacao->ultima_execucao === $hoje) {
            return false;
        }

        $dataInicio = Carbon::parse($automacao->data_inicio)->toDateString();

        if ($hoje < $dataInicio) {
            return false;
        }

        // Aniversário: roda todo dia (os destinatários são os aniversariantes do dia)
        if ($automacao->tipo_execucao === 'aniversario') {
            return true;
        }

        // Mensal: só no dia do mês configurado
        if (!empty($automacao->repetir_dias)) {
            return now()->day === (int) $automacao->repetir_dias;
        }

        // Intervalo: na data de início e depois a cada intervalo_dias
        if (!$automacao->ultima_execucao) {
            return true;
        }

        $proxima = Carbon::parse($automacao->ultima_execucao)
            ->addDays($automacao->intervalo_dias)
            ->toDateString();

        return $hoje >= $proxima;
    }

    private function destinatarios(Automacao $automacao): Collection
    {
        $query = Associado::whereHas('situacoes', fn ($q) => $q->where('situacoes.id', $automacao->situacao_id))
            ->with('contato');

        if ($automacao->tipo_execucao === 'aniversario') {
            $query->whereMonth('dt_nasc', now()->month)
                ->whereDay('dt_nasc', now()->day);
        }

        return $query->get();
    }
}
