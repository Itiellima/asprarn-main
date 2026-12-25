<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * "Pix copia e cola" (BR Code do Banco Central) para chave Pix com valor e identificador, sem contrato com banco.
 * O associado paga pelo app do banco dele; o identificador (txid) volta no extrato e ajuda na conferência.
 */
class PixEstatico
{
    public static function gerar(string $chave, string $recebedor, string $cidade, float $valor, string $txid): string
    {
        $campo = fn (string $id, string $v) => $id . str_pad((string) strlen($v), 2, '0', STR_PAD_LEFT) . $v;
        $limpar = fn (string $s, int $max) => mb_substr(trim(preg_replace('/[^A-Z0-9 ]/', '', strtoupper(Str::ascii($s)))), 0, $max);
        $txid = substr(preg_replace('/[^A-Za-z0-9]/', '', $txid), 0, 25) ?: '***';

        $conta = $campo('00', 'br.gov.bcb.pix') . $campo('01', trim($chave));
        $payload = $campo('00', '01')
            . $campo('26', $conta)
            . $campo('52', '0000')
            . $campo('53', '986')
            . ($valor > 0 ? $campo('54', number_format($valor, 2, '.', '')) : '')
            . $campo('58', 'BR')
            . $campo('59', $limpar($recebedor, 25) ?: 'ASPRA')
            . $campo('60', $limpar($cidade, 15) ?: 'NATAL')
            . $campo('62', $campo('05', $txid))
            . '6304';

        return $payload . self::crc16($payload);
    }

    /** CRC16-CCITT (0xFFFF), como pede o padrão do BR Code */
    public static function crc16(string $dados): string
    {
        $crc = 0xFFFF;
        for ($i = 0, $n = strlen($dados); $i < $n; $i++) {
            $crc ^= ord($dados[$i]) << 8;
            for ($b = 0; $b < 8; $b++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
