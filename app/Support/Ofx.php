<?php

namespace App\Support;

use Carbon\Carbon;
use DomainException;

/**
 * OFX: leitura do extrato que o banco fornece (OFX 1.x em SGML ou 2.x em XML) e geração de OFX
 * dos lançamentos pagos, para o contador importar no sistema contábil dele.
 */
class Ofx
{
    /**
     * @return array{banco: ?string, agencia: ?string, conta: ?string, inicio: ?string, fim: ?string, transacoes: array<int, array{fitid: string, data: string, valor: float, tipo: string, descricao: string}>}
     */
    public function ler(string $conteudo): array
    {
        if (!str_contains(strtoupper($conteudo), '<OFX>')) {
            throw new DomainException('Isto não parece um arquivo OFX. No site ou aplicativo do banco, exporte o extrato em "OFX" (às vezes chamado de "Money").');
        }
        $conteudo = mb_convert_encoding($conteudo, 'UTF-8', mb_detect_encoding($conteudo, ['UTF-8', 'ISO-8859-1', 'Windows-1252'], true) ?: 'ISO-8859-1');
        $campo = function (string $bloco, string $tag): ?string {
            return preg_match('/<' . $tag . '>\s*([^<\r\n]*)/i', $bloco, $m) ? trim(html_entity_decode($m[1])) : null;
        };
        $transacoes = [];
        preg_match_all('/<STMTTRN>(.*?)(?:<\/STMTTRN>|(?=<STMTTRN>)|(?=<\/BANKTRANLIST>))/is', $conteudo, $blocos);
        foreach ($blocos[1] as $i => $b) {
            $valor = (float) str_replace(',', '.', (string) $campo($b, 'TRNAMT'));
            $data = $this->data($campo($b, 'DTPOSTED'));
            if (!$data || $valor == 0.0) {
                continue;
            }
            $descricao = trim(implode(' – ', array_unique(array_filter([$campo($b, 'NAME'), $campo($b, 'MEMO')]))));
            $transacoes[] = [
                'fitid' => $campo($b, 'FITID') ?: md5($data . $valor . $descricao . $i),
                'data' => $data, 'valor' => round($valor, 2), 'tipo' => $valor > 0 ? 'credito' : 'debito',
                'descricao' => mb_substr($descricao ?: (string) $campo($b, 'TRNTYPE'), 0, 250),
            ];
        }

        return [
            'banco' => $campo($conteudo, 'BANKID'), 'agencia' => $campo($conteudo, 'BRANCHID'), 'conta' => $campo($conteudo, 'ACCTID'),
            'inicio' => $this->data($campo($conteudo, 'DTSTART')), 'fim' => $this->data($campo($conteudo, 'DTEND')),
            'transacoes' => $transacoes,
        ];
    }

    private function data(?string $v): ?string
    {
        if (!$v || !preg_match('/^(\d{4})(\d{2})(\d{2})/', $v, $m)) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
    }

    /** @param array<int, array{id: string, data: string, valor: float, descricao: string}> $movimentos valor positivo = entrada */
    public function gerar(array $movimentos, Carbon $inicio, Carbon $fim, ?string $banco = null, ?string $agencia = null, ?string $conta = null, float $saldo = 0): string
    {
        $limpa = fn ($s) => htmlspecialchars(mb_substr(preg_replace('/\s+/', ' ', (string) $s), 0, 250), ENT_XML1, 'UTF-8');
        $agora = now()->format('YmdHis');
        $trn = '';
        foreach ($movimentos as $m) {
            $trn .= "<STMTTRN>\n<TRNTYPE>" . ($m['valor'] >= 0 ? 'CREDIT' : 'DEBIT') . "\n<DTPOSTED>" . Carbon::parse($m['data'])->format('Ymd') . "120000[-3:BRT]\n"
                . '<TRNAMT>' . number_format($m['valor'], 2, '.', '') . "\n<FITID>" . $limpa($m['id']) . "\n<MEMO>" . $limpa($m['descricao']) . "\n</STMTTRN>\n";
        }

        return "OFXHEADER:100\nDATA:OFXSGML\nVERSION:102\nSECURITY:NONE\nENCODING:UTF-8\nCHARSET:NONE\nCOMPRESSION:NONE\nOLDFILEUID:NONE\nNEWFILEUID:NONE\n\n"
            . "<OFX>\n<SIGNONMSGSRSV1>\n<SONRS>\n<STATUS>\n<CODE>0\n<SEVERITY>INFO\n</STATUS>\n<DTSERVER>{$agora}[-3:BRT]\n<LANGUAGE>POR\n</SONRS>\n</SIGNONMSGSRSV1>\n"
            . "<BANKMSGSRSV1>\n<STMTTRNRS>\n<TRNUID>1\n<STATUS>\n<CODE>0\n<SEVERITY>INFO\n</STATUS>\n<STMTRS>\n<CURDEF>BRL\n<BANKACCTFROM>\n<BANKID>" . $limpa($banco ?: '0000')
            . "\n<BRANCHID>" . $limpa($agencia ?: '0000') . "\n<ACCTID>" . $limpa($conta ?: 'ASPRA') . "\n<ACCTTYPE>CHECKING\n</BANKACCTFROM>\n<BANKTRANLIST>\n<DTSTART>"
            . $inicio->format('Ymd') . "\n<DTEND>" . $fim->format('Ymd') . "\n" . $trn . "</BANKTRANLIST>\n<LEDGERBAL>\n<BALAMT>" . number_format($saldo, 2, '.', '') . "\n<DTASOF>"
            . $fim->format('Ymd') . "\n</LEDGERBAL>\n</STMTRS>\n</STMTTRNRS>\n</BANKMSGSRSV1>\n</OFX>\n";
    }
}
