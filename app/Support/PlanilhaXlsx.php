<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Gera planilha Excel (.xlsx) sem biblioteca externa: uma ou mais abas, cabeçalho em negrito,
 * números como número (o contador soma direto no Excel) e o resto como texto.
 */
class PlanilhaXlsx
{
    /**
     * @param array<string, array{0: string[], 1: array<int, array<int, mixed>>, 2?: array}> $abas  nome => [cabeçalho, linhas, opções]
     *   opções: 'larguras' => [largura de cada coluna]; 'listas' => ['D' => ['formula' => '"a,b"', 'livre' => bool]] (lista para escolher; livre = aceita outro valor)
     */
    public function gerar(array $abas): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível montar a planilha.');
        }
        $n = 0;
        $sheets = $rels = $overrides = '';
        foreach ($abas as $nome => $aba) {
            [$cabecalho, $linhas] = $aba;
            $n++;
            $nomeAba = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', (string) $nome), 0, 31) ?: "Aba {$n}";
            $sheets .= '<sheet name="' . $this->x($nomeAba) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
            $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
            $overrides .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $zip->addFromString("xl/worksheets/sheet{$n}.xml", $this->aba($cabecalho, $linhas, $aba[2] ?? []));
        }
        $rels .= '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $overrides . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $sheets . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>');
        // estilos: 0 normal, 1 cabeçalho em negrito com fundo, 2 número 0,00
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFDCE6F2"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="3"><xf/><xf fontId="1" fillId="2" applyFont="1" applyFill="1"/><xf numFmtId="164" applyNumberFormat="1"/></cellXfs></styleSheet>');
        $zip->close();
        $conteudo = file_get_contents($tmp);
        @unlink($tmp);

        return $conteudo;
    }

    private function aba(array $cabecalho, array $linhas, array $opcoes = []): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        if (!empty($opcoes['larguras'])) {
            $xml .= '<cols>';
            foreach (array_values($opcoes['larguras']) as $i => $largura) {
                $xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (float) $largura . '" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }
        $xml .= '<sheetData>';
        $xml .= $this->linha(1, $cabecalho, true);
        $r = 1;
        foreach ($linhas as $l) {
            $xml .= $this->linha(++$r, array_values($l), false);
        }

        $xml .= '</sheetData>';
        if (!empty($opcoes['listas'])) {
            $xml .= '<dataValidations count="' . count($opcoes['listas']) . '">';
            foreach ($opcoes['listas'] as $coluna => $lista) {
                $xml .= '<dataValidation type="list" allowBlank="1" showErrorMessage="1"' . ($lista['livre'] ? ' errorStyle="warning"' : '')
                    . " sqref=\"{$coluna}2:{$coluna}1000\"><formula1>" . $this->x($lista['formula']) . '</formula1></dataValidation>';
            }
            $xml .= '</dataValidations>';
        }

        return $xml . '</worksheet>';
    }

    private function linha(int $r, array $valores, bool $cabecalho): string
    {
        $xml = '<row r="' . $r . '">';
        foreach ($valores as $i => $v) {
            $ref = $this->coluna($i) . $r;
            if (!$cabecalho && (is_int($v) || is_float($v))) {
                $xml .= '<c r="' . $ref . '" s="2"><v>' . $v . '</v></c>';
            } elseif ($v !== null && $v !== '') {
                $xml .= '<c r="' . $ref . '" t="inlineStr"' . ($cabecalho ? ' s="1"' : '') . '><is><t xml:space="preserve">' . $this->x((string) $v) . '</t></is></c>';
            }
        }

        return $xml . '</row>';
    }

    private function coluna(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }

        return $s;
    }

    private function x(string $s): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
