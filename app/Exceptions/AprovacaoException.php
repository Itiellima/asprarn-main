<?php

namespace App\Exceptions;

use RuntimeException;

/** Regra que impediu um pedido de autorização ou a execução dele. A mensagem é para o usuário final. */
class AprovacaoException extends RuntimeException
{
}
