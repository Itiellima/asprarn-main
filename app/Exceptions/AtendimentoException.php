<?php

namespace App\Exceptions;

use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Regra do atendimento que impediu a ação. A mensagem é para o usuário final.
 * Em conflito de horário, $conflitos traz os atendimentos que batem com o horário pedido.
 */
class AtendimentoException extends RuntimeException
{
    public Collection $conflitos;

    public function __construct(string $mensagem, ?Collection $conflitos = null)
    {
        parent::__construct($mensagem);
        $this->conflitos = $conflitos ?? collect();
    }

    public function ehConflito(): bool
    {
        return $this->conflitos->isNotEmpty();
    }
}
