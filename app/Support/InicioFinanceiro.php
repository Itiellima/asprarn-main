<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Data em que o financeiro passa a ser feito no sistema (FINANCEIRO_INICIO no .env, ex.: 2027-01-01).
 * Antes dela, os pagamentos de mensalidade servem só de histórico (quem pagou): não geram receita,
 * despesa nem entram na prestação de contas. Sem a data configurada, tudo funciona como antes.
 */
class InicioFinanceiro
{
    public static function data(): ?CarbonInterface
    {
        $valor = config('financeiro.inicio');

        return $valor ? Carbon::parse($valor)->startOfDay() : null;
    }

    public static function ehHistorico($data): bool
    {
        $inicio = self::data();

        return $inicio !== null && $data !== null && Carbon::parse($data)->lt($inicio);
    }

    public static function descricao(): ?string
    {
        return self::data()?->format('d/m/Y');
    }
}
