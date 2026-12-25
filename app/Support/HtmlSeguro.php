<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Limpa o HTML do editor de documentos do Protocolo: só ficam as marcas de formatação de texto
 * (parágrafo, negrito, itálico, sublinhado, listas, títulos, tabela, citação) e o alinhamento.
 * Script, link, imagem, evento (onclick...) e estilo livre são removidos.
 */
class HtmlSeguro
{
    private const TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'h2', 'h3', 'h4',
        'blockquote', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'div', 'span', 'hr', 'sub', 'sup', 'strike'];

    private const ALINHAMENTOS = ['left', 'center', 'right', 'justify'];

    public static function limpar(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="raiz">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();

        $raiz = $dom->getElementById('raiz');
        if (!$raiz) {
            return e(strip_tags($html));
        }
        self::filtrar($raiz);

        $saida = '';
        foreach ($raiz->childNodes as $filho) {
            $saida .= $dom->saveHTML($filho);
        }

        return trim($saida);
    }

    /** Texto puro (para busca, hash legível e avisos) */
    public static function texto(?string $html): string
    {
        $t = preg_replace(['/<br\s*\/?>/i', '/<\/(p|div|li|h[2-4]|tr)>/i'], "\n", (string) $html);

        return trim(html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function filtrar(DOMNode $no): void
    {
        foreach (iterator_to_array($no->childNodes) as $filho) {
            if ($filho->nodeType === XML_COMMENT_NODE || $filho->nodeType === XML_PI_NODE) {
                $no->removeChild($filho);
                continue;
            }
            if (!$filho instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($filho->tagName);

            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta', 'img', 'svg', 'math', 'video', 'audio'], true)) {
                $no->removeChild($filho); // some com o conteúdo
                continue;
            }

            self::filtrar($filho);

            if (!in_array($tag, self::TAGS, true)) {
                // Desembrulha: mantém o texto, tira a marca (ex.: <a>, <font>)
                while ($filho->firstChild) {
                    $no->insertBefore($filho->firstChild, $filho);
                }
                $no->removeChild($filho);
                continue;
            }

            // Atributos: só alinhamento de texto e mescla de células
            $alinhamento = null;
            if (preg_match('/text-align\s*:\s*(left|center|right|justify)/i', (string) $filho->getAttribute('style'), $m)) {
                $alinhamento = strtolower($m[1]);
            } elseif (in_array(strtolower((string) $filho->getAttribute('align')), self::ALINHAMENTOS, true)) {
                $alinhamento = strtolower($filho->getAttribute('align'));
            }
            $colspan = (int) $filho->getAttribute('colspan');
            $rowspan = (int) $filho->getAttribute('rowspan');
            foreach (iterator_to_array($filho->attributes) as $attr) {
                $filho->removeAttribute($attr->name);
            }
            if ($alinhamento) {
                $filho->setAttribute('style', "text-align:{$alinhamento}");
            }
            if (in_array($tag, ['td', 'th'], true)) {
                if ($colspan > 1 && $colspan <= 20) {
                    $filho->setAttribute('colspan', (string) $colspan);
                }
                if ($rowspan > 1 && $rowspan <= 50) {
                    $filho->setAttribute('rowspan', (string) $rowspan);
                }
            }
        }
    }
}
