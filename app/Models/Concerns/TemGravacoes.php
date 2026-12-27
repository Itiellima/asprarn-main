<?php

namespace App\Models\Concerns;

/** Gravações de um videoatendimento ou de uma reunião, guardadas em partes numeradas */
trait TemGravacoes
{
    /** Depois de parar ou encerrar, o navegador ainda manda o trecho final */
    public const SEGUNDOS_TRECHO_FINAL = 60;

    public function initializeTemGravacoes(): void
    {
        $this->mergeCasts(['gravacoes' => 'array', 'gravacao_parada_em' => 'datetime']);
    }

    /** Uma linha por gravação: ['parte' => onde começa, 'em' => data e hora ou null] */
    public function gravacoesSalvas(): array
    {
        if (!$this->gravacao_arquivo || $this->gravacao_partes < 1) {
            return [];
        }

        return $this->gravacoes ?: [['parte' => 1, 'em' => null]];
    }

    /** Partes da gravação nº $n (a primeira é 1), ou vazio se ela não existe */
    public function partesDaGravacao(int $n): array
    {
        $lista = $this->gravacoesSalvas();
        if (!isset($lista[$n - 1])) {
            return [];
        }

        return range($lista[$n - 1]['parte'], isset($lista[$n]) ? $lista[$n]['parte'] - 1 : $this->gravacao_partes);
    }

    public function aceitaTrecho(): bool
    {
        return in_array($this->gravacao, ['aceita', 'gravando'], true)
            || (in_array($this->gravacao, ['gravada', 'nao'], true) && $this->gravacao_parada_em?->gt(now()->subSeconds(self::SEGUNDOS_TRECHO_FINAL)));
    }

    /** O que muda ao parar a gravação ou encerrar a chamada */
    public function camposAoParar(): array
    {
        if (!in_array($this->gravacao, ['pedida', 'aceita', 'gravando'], true)) {
            return [];
        }

        return ['gravacao' => $this->gravacao_partes > 0 ? 'gravada' : 'nao']
            + ($this->gravacao === 'pedida' ? ['gravacao_parada_em' => null] : ['gravacao_parada_em' => now()]);
    }
}
