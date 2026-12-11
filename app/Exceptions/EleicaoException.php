<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Regra da eleição que impediu a ação (prazo, eleitor fora da lista, voto repetido...).
 * A mensagem é escrita para o usuário final: o controller mostra como está.
 */
class EleicaoException extends RuntimeException
{
}
