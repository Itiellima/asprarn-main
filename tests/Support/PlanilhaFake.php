<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * Gera planilhas .xlsx mínimas para os testes, no mesmo formato do Consig:
 * linhas de título acima do cabeçalho, textos compartilhados e datas como número serial.
 */
class PlanilhaFake
{
    /** @param array<int, array<int, mixed>> $linhas  (string = texto; int/float = número) */
    public static function xlsx(array $linhas, string $nome = 'planilha.xlsx', array $outrasAbas = []): UploadedFile
    {
        $caminho = tempnam(sys_get_temp_dir(), 'xlsx');
        $textos = [];
        $abas = array_merge([$linhas], $outrasAbas);

        $xmlAbas = [];
        foreach ($abas as $conteudo) {
            $rows = '';
            foreach ($conteudo as $r => $linha) {
                $cells = '';
                foreach (array_values($linha) as $c => $valor) {
                    if ($valor === null) {
                        continue;
                    }
                    $ref = self::coluna($c) . ($r + 1);
                    if (is_int($valor) || is_float($valor)) {
                        $cells .= "<c r=\"{$ref}\"><v>{$valor}</v></c>";
                    } else {
                        $indice = array_search($valor, $textos, true);
                        if ($indice === false) {
                            $textos[] = $valor;
                            $indice = count($textos) - 1;
                        }
                        $cells .= "<c r=\"{$ref}\" t=\"s\"><v>{$indice}</v></c>";
                    }
                }
                $rows .= '<row r="' . ($r + 1) . "\">{$cells}</row>";
            }
            $xmlAbas[] = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $rows . '</sheetData></worksheet>';
        }

        $si = implode('', array_map(fn ($t) => '<si><t>' . htmlspecialchars($t, ENT_XML1) . '</t></si>', $textos));

        $sheets = '';
        $rels = '';
        foreach ($xmlAbas as $i => $x) {
            $n = $i + 1;
            $sheets .= "<sheet name=\"Aba{$n}\" sheetId=\"{$n}\" r:id=\"rId{$n}\"/>";
            $rels .= "<Relationship Id=\"rId{$n}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$n}.xml\"/>";
        }

        $zip = new ZipArchive();
        $zip->open($caminho, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $sheets . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . $si . '</sst>');
        foreach ($xmlAbas as $i => $x) {
            $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $x);
        }
        // Data fixa nas entradas do zip: senão a mesma planilha gerada duas vezes, em segundos
        // diferentes, sai com bytes (e hash) diferentes e o teste de "mesma planilha" falha às vezes
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $zip->setMtimeIndex($i, mktime(0, 0, 0, 1, 1, 2026));
        }
        $zip->close();

        return new UploadedFile($caminho, $nome, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /** Planilha detalhada no formato do Consig. Cada desconto: [nome, cpf, valor, especie?, situacao?] */
    public static function folha(array $descontos, int $serialMes = 46296, string $nome = 'relatorio_pagamento_677_10_2026.xlsx'): UploadedFile
    {
        $linhas = [
            [null, null, null, null, null, null, 'ASSOCIACAO DOS PRACAS DA POLICIA MILITAR DO RN - ASPRA PM/RN'],
            ['nome', 'cpf', 'matricula', 'vinculo', 'pensao', 'situacao', 'secretaria', 'empresa', 'especie', 'valor', 'numfolha', 'tipofolha', 'mes_referencia', 'setor', 'numerocontrato'],
        ];

        foreach ($descontos as $i => $d) {
            $linhas[] = [
                $d[0], (int) $d[1], 1600000 + $i, 1, 0, $d[4] ?? 'ATIVO', 'POLICIA MILITAR PM', 'GOVERNO DO ESTADO RN',
                $d[3] ?? 'MENSALIDADE', $d[2], 1, 'NORMAL', $serialMes, 'POLICIA MILITAR PM', 'SEM NUMERO DE CONTRATO',
            ];
        }

        return self::xlsx($linhas, $nome);
    }

    public static function resumo(array $secretarias, string $nome = 'relatorio_pagamento_por_secretaria_677_10_2026.xlsx'): UploadedFile
    {
        $linhas = [
            [null, 'ASSOCIACAO DOS PRACAS DA POLICIA MILITAR DO RN - ASPRA PM/RN'],
            [],
            ['mesreferencia', 'secretaria', 'empresa', 'numfolha', 'tipofolha', 'total', 'FUNDEB', 'Líquido'],
        ];
        $total = 0;
        $ret = 0;
        foreach ($secretarias as [$sec, $t, $f]) {
            $linhas[] = [46296, $sec, 'GOVERNO DO ESTADO RN', 1, 'NORMAL', $t, $f, round($t - $f, 2)];
            $total += $t;
            $ret += $f;
        }
        $linhas[] = [null, null, null, null, 'TOTAL', $total, $ret, round($total - $ret, 2)];

        return self::xlsx($linhas, $nome);
    }

    private static function coluna(int $indice): string
    {
        $letras = '';
        $indice++;
        while ($indice > 0) {
            $resto = ($indice - 1) % 26;
            $letras = chr(65 + $resto) . $letras;
            $indice = intdiv($indice - 1, 26);
        }

        return $letras;
    }
}
