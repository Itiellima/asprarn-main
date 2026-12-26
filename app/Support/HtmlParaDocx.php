<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use RuntimeException;
use ZipArchive;

/**
 * Transforma o texto do editor (HTML já limpo por HtmlSeguro) num arquivo Word (.docx), sem biblioteca externa.
 * Padrão de peça: Times New Roman 12, justificado, recuo de 1,5 cm na primeira linha, espaço 1,5,
 * margens 3/2/2,5/2 cm; títulos centralizados em negrito; citação recuada 4 cm em 11.
 *
 * Se for passado um "papel timbrado" (.docx com o campo ${corpo} num parágrafo), o texto entra no lugar
 * desse parágrafo e o resto do arquivo (cabeçalho, rodapé, logotipo, margens) fica como está.
 */
class HtmlParaDocx
{
    public function gerar(string $html, ?string $timbre = null): string
    {
        $corpo = $this->corpo(HtmlSeguro::limpar($html));

        return $timbre ? $this->noTimbre($corpo, $timbre) : $this->simples($corpo);
    }

    /** O timbre tem ${corpo}? */
    public static function temCampoCorpo(string $docx): bool
    {
        $zip = new ZipArchive();
        if ($zip->open($docx) !== true) {
            return false;
        }
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        return str_contains(preg_replace('/<[^>]+>/', '', $xml), '${corpo}');
    }

    private function corpo(string $html): string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="r">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        $raiz = $dom->getElementById('r') ?? $dom->documentElement;
        $saida = '';
        $soltos = [];
        foreach ($raiz->childNodes as $n) {
            if ($n instanceof DOMElement && in_array(strtolower($n->tagName), ['p', 'div', 'h2', 'h3', 'h4', 'blockquote', 'ul', 'ol', 'table', 'hr'], true)) {
                if ($soltos) {
                    $saida .= $this->paragrafo($soltos, 'p');
                    $soltos = [];
                }
                $saida .= $this->bloco($n);
            } else {
                $soltos[] = $n;
            }
        }
        if ($soltos) {
            $saida .= $this->paragrafo($soltos, 'p');
        }

        return $saida ?: $this->paragrafo([], 'p');
    }

    private function bloco(DOMElement $n, string $estilo = ''): string
    {
        $tag = strtolower($n->tagName);
        $alinha = $this->alinhamento($n);

        return match ($tag) {
            'h2', 'h3', 'h4' => $this->paragrafo(iterator_to_array($n->childNodes), 'titulo', $alinha ?: 'center'),
            'blockquote' => $this->paragrafo(iterator_to_array($n->childNodes), 'citacao', $alinha),
            'ul', 'ol' => $this->lista($n, $tag === 'ol'),
            'table' => $this->tabela($n),
            'hr' => '<w:p><w:pPr><w:pBdr><w:bottom w:val="single" w:sz="6" w:space="1" w:color="auto"/></w:pBdr></w:pPr></w:p>',
            default => $this->paragrafo(iterator_to_array($n->childNodes), $estilo ?: 'p', $alinha),
        };
    }

    private function alinhamento(DOMElement $n): ?string
    {
        if (preg_match('/text-align:\s*(left|center|right|justify)/i', (string) $n->getAttribute('style'), $m)) {
            return ['left' => 'left', 'center' => 'center', 'right' => 'right', 'justify' => 'both'][strtolower($m[1])];
        }

        return null;
    }

    /** @param DOMNode[] $nos */
    private function paragrafo(array $nos, string $tipo, ?string $alinha = null): string
    {
        $pPr = match ($tipo) {
            'titulo' => '<w:spacing w:before="120" w:after="240" w:line="360" w:lineRule="auto"/><w:ind w:firstLine="0"/>',
            'citacao' => '<w:spacing w:after="240" w:line="240" w:lineRule="auto"/><w:ind w:left="2268" w:firstLine="0"/>',
            'item' => '<w:spacing w:after="80" w:line="360" w:lineRule="auto"/><w:ind w:left="1134" w:hanging="284"/>',
            'celula' => '<w:spacing w:after="0" w:line="240" w:lineRule="auto"/><w:ind w:firstLine="0"/>',
            default => '<w:spacing w:after="120" w:line="360" w:lineRule="auto"/><w:ind w:firstLine="851"/>',
        };
        $jc = $alinha ?? ($tipo === 'celula' ? 'left' : 'both');
        $base = ['b' => $tipo === 'titulo', 'i' => false, 'u' => false, 's' => false, 'sup' => false, 'sz' => $tipo === 'citacao' ? 22 : 24];
        $runs = '';
        foreach ($nos as $no) {
            $runs .= $this->runs($no, $base);
        }

        return '<w:p><w:pPr>' . $pPr . '<w:jc w:val="' . $jc . '"/></w:pPr>' . $runs . '</w:p>';
    }

    private function runs(DOMNode $no, array $fmt): string
    {
        if ($no->nodeType === XML_TEXT_NODE) {
            $t = str_replace(["\r", "\n"], ' ', $no->nodeValue);
            if ($t === '') {
                return '';
            }
            $rPr = '<w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/>'
                . ($fmt['b'] ? '<w:b/>' : '') . ($fmt['i'] ? '<w:i/>' : '') . ($fmt['s'] ? '<w:strike/>' : '')
                . ($fmt['u'] ? '<w:u w:val="single"/>' : '') . ($fmt['sup'] ? '<w:vertAlign w:val="superscript"/>' : '')
                . '<w:sz w:val="' . $fmt['sz'] . '"/><w:szCs w:val="' . $fmt['sz'] . '"/>';

            return '<w:r><w:rPr>' . $rPr . '</w:rPr><w:t xml:space="preserve">' . htmlspecialchars($t, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t></w:r>';
        }
        if (!$no instanceof DOMElement) {
            return '';
        }
        $tag = strtolower($no->tagName);
        if ($tag === 'br') {
            return '<w:r><w:br/></w:r>';
        }
        $fmt['b'] = $fmt['b'] || in_array($tag, ['strong', 'b'], true);
        $fmt['i'] = $fmt['i'] || in_array($tag, ['em', 'i'], true);
        $fmt['u'] = $fmt['u'] || $tag === 'u';
        $fmt['s'] = $fmt['s'] || in_array($tag, ['s', 'strike'], true);
        $fmt['sup'] = $fmt['sup'] || $tag === 'sup';
        $saida = '';
        foreach ($no->childNodes as $filho) {
            $saida .= $this->runs($filho, $fmt);
        }

        return $saida;
    }

    private function lista(DOMElement $n, bool $numerada): string
    {
        $saida = '';
        $i = 0;
        foreach ($n->childNodes as $li) {
            if ($li instanceof DOMElement && strtolower($li->tagName) === 'li') {
                $i++;
                $marca = $n->ownerDocument->createTextNode(($numerada ? "{$i}. " : '• '));
                $saida .= $this->paragrafo(array_merge([$marca], iterator_to_array($li->childNodes)), 'item');
            }
        }

        return $saida;
    }

    private function tabela(DOMElement $n): string
    {
        $linhas = '';
        foreach ($n->getElementsByTagName('tr') as $tr) {
            $celulas = '';
            foreach ($tr->childNodes as $td) {
                if ($td instanceof DOMElement && in_array(strtolower($td->tagName), ['td', 'th'], true)) {
                    $celulas .= '<w:tc><w:tcPr><w:tcW w:w="0" w:type="auto"/></w:tcPr>' . $this->paragrafo(iterator_to_array($td->childNodes), 'celula') . '</w:tc>';
                }
            }
            $linhas .= '<w:tr>' . $celulas . '</w:tr>';
        }
        $borda = '<w:top w:val="single" w:sz="4" w:color="000000"/><w:left w:val="single" w:sz="4" w:color="000000"/><w:bottom w:val="single" w:sz="4" w:color="000000"/><w:right w:val="single" w:sz="4" w:color="000000"/><w:insideH w:val="single" w:sz="4" w:color="000000"/><w:insideV w:val="single" w:sz="4" w:color="000000"/>';

        return '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>' . $borda . '</w:tblBorders></w:tblPr>' . $linhas . '</w:tbl><w:p/>';
    }

    private function simples(string $corpo): string
    {
        $ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
        $doc = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document ' . $ns . '><w:body>' . $corpo
            . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1418" w:right="1134" w:bottom="1134" w:left="1701" w:header="709" w:footer="709" w:gutter="0"/></w:sectPr></w:body></w:document>';
        $tmp = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível montar o arquivo Word.');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('word/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/><w:sz w:val="24"/><w:szCs w:val="24"/><w:lang w:val="pt-BR"/></w:rPr></w:rPrDefault></w:docDefaults></w:styles>');
        $zip->addFromString('word/document.xml', $doc);
        $zip->close();
        $conteudo = file_get_contents($tmp);
        @unlink($tmp);

        return $conteudo;
    }

    private function noTimbre(string $corpo, string $timbre): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'docx');
        copy($timbre, $tmp);
        $zip = new ZipArchive();
        if ($zip->open($tmp) !== true) {
            throw new RuntimeException('Não foi possível abrir o papel timbrado.');
        }
        $xml = (string) $zip->getFromName('word/document.xml');
        $xml = app(\App\Services\Juridico\GeradorPeca::class)->juntarCampos($xml);
        // Troca o parágrafo inteiro que tem ${corpo} pelos parágrafos do texto
        $novo = preg_replace('/<w:p\b(?:(?!<\/w:p>).)*\$\{corpo\}(?:(?!<\/w:p>).)*<\/w:p>/s', str_replace(['\\', '$'], ['\\\\', '\\$'], $corpo), $xml, 1, $n);
        if (!$n) {
            $zip->close();
            @unlink($tmp);

            return $this->simples($corpo);
        }
        $zip->addFromString('word/document.xml', $novo);
        $zip->close();
        $conteudo = file_get_contents($tmp);
        @unlink($tmp);

        return $conteudo;
    }
}
