<?php

namespace App\Support;

use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Lê planilhas .xlsx (Excel) e .csv sem biblioteca externa.
 *
 * O .xlsx é um arquivo zip com XML dentro: lê os textos compartilhados e a primeira
 * aba que tiver uma linha de cabeçalho com as colunas pedidas (ex.: "cpf").
 * Devolve as linhas como [coluna_normalizada => valor], a partir da linha de cabeçalho
 * (títulos acima dela, como "ASSOCIACAO DOS PRACAS...", são ignorados).
 */
class LeitorPlanilha
{
    /**
     * @param  string[]  $colunasObrigatorias  colunas que identificam o cabeçalho (já normalizadas)
     * @param  bool  $comNumero  inclui em cada registro '_linha', o número da linha como aparece no Excel
     * @return array<int, array<string, mixed>>
     */
    public function ler(string $caminho, string $nomeOriginal, array $colunasObrigatorias, bool $comNumero = false): array
    {
        $extensao = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));

        $abas = match ($extensao) {
            'xlsx', 'xlsm' => $this->abasXlsx($caminho),
            'csv', 'txt' => [$this->linhasCsv($caminho)],
            default => throw new RuntimeException('Formato não aceito. Envie a planilha em Excel (.xlsx) ou CSV.'),
        };

        foreach ($abas as $linhas) {
            $resultado = $this->comCabecalho($linhas, $colunasObrigatorias, $comNumero);
            if ($resultado !== null) {
                return $resultado;
            }
        }

        throw new RuntimeException('Não encontrei na planilha o cabeçalho com as colunas: ' . implode(', ', $colunasObrigatorias) . '.');
    }

    public static function normalizarColuna($coluna): string
    {
        return (string) Str::of((string) $coluna)->ascii()->lower()->trim()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_');
    }

    /** Data serial do Excel (ex.: 46296) para AAAA-MM-DD */
    public static function dataExcel(float $serial): string
    {
        return gmdate('Y-m-d', (int) round(($serial - 25569) * 86400));
    }

    /** As chaves de $linhas são o número da linha no arquivo, começando em 0 (o Excel pula as linhas vazias) */
    private function comCabecalho(array $linhas, array $obrigatorias, bool $comNumero): ?array
    {
        foreach (array_keys($linhas) as $i => $chave) {
            $linha = $linhas[$chave];
            $colunas = array_map([self::class, 'normalizarColuna'], $linha);

            if (array_diff($obrigatorias, $colunas) !== []) {
                if ($i > 15) {
                    return null; // o cabeçalho fica no topo; não vale a pena procurar mais
                }
                continue;
            }

            $dados = [];
            foreach (array_slice($linhas, $i + 1, null, true) as $numero => $valores) {
                if (!array_filter($valores, fn ($v) => trim((string) $v) !== '')) {
                    continue;
                }
                $registro = $comNumero ? ['_linha' => $numero + 1] : [];
                foreach ($colunas as $pos => $coluna) {
                    if ($coluna !== '') {
                        $registro[$coluna] = isset($valores[$pos]) ? (is_string($valores[$pos]) ? trim($valores[$pos]) : $valores[$pos]) : null;
                    }
                }
                $dados[] = $registro;
            }

            return $dados;
        }

        return null;
    }

    /** @return array<int, array<int, array<int, mixed>>> linhas de cada aba, na ordem das abas */
    private function abasXlsx(string $caminho): array
    {
        $zip = new ZipArchive();
        if ($zip->open($caminho) !== true) {
            throw new RuntimeException('Não foi possível abrir o arquivo Excel. Confira se ele não está corrompido.');
        }

        try {
            $textos = $this->textosCompartilhados($zip);
            $abas = [];

            foreach ($this->caminhosDasAbas($zip) as $arquivoAba) {
                $xml = $zip->getFromName($arquivoAba);
                if ($xml === false) {
                    continue;
                }
                $abas[] = $this->linhasDaAba($this->xml($xml), $textos);
            }

            return $abas;
        } finally {
            $zip->close();
        }
    }

    private function textosCompartilhados(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $textos = [];
        foreach ($this->xml($xml)->si as $si) {
            // Texto simples (<t>) ou com formatação em partes (<r><t>)
            if (isset($si->t)) {
                $textos[] = (string) $si->t;
            } else {
                $texto = '';
                foreach ($si->r as $r) {
                    $texto .= (string) $r->t;
                }
                $textos[] = $texto;
            }
        }

        return $textos;
    }

    /** Abas na ordem em que aparecem no Excel */
    private function caminhosDasAbas(ZipArchive $zip): array
    {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbook === false || $rels === false) {
            return ['xl/worksheets/sheet1.xml'];
        }

        $alvos = [];
        foreach ($this->xml($rels)->Relationship as $rel) {
            $alvos[(string) $rel['Id']] = (string) $rel['Target'];
        }

        $caminhos = [];
        $wb = $this->xml($workbook);
        foreach ($wb->sheets->sheet as $sheet) {
            $id = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            if (isset($alvos[$id])) {
                $alvo = ltrim($alvos[$id], '/');
                $caminhos[] = str_starts_with($alvo, 'xl/') ? $alvo : 'xl/' . $alvo;
            }
        }

        return $caminhos ?: ['xl/worksheets/sheet1.xml'];
    }

    private function linhasDaAba(SimpleXMLElement $aba, array $textos): array
    {
        $linhas = [];

        foreach ($aba->sheetData->row as $row) {
            $linha = [];
            foreach ($row->c as $c) {
                $coluna = $this->indiceColuna(preg_replace('/\d+/', '', (string) $c['r']));
                $tipo = (string) $c['t'];
                $valor = isset($c->v) ? (string) $c->v : null;

                $linha[$coluna] = match ($tipo) {
                    's' => $textos[(int) $valor] ?? '',
                    'inlineStr' => (string) $c->is->t,
                    'b' => $valor === '1',
                    'str', 'e' => $valor,
                    default => $valor === null ? null : (is_numeric($valor) ? $valor + 0 : $valor),
                };
            }

            if ($linha) {
                $max = max(array_keys($linha));
                $numero = (int) $row['r'] > 0 ? (int) $row['r'] - 1 : count($linhas);
                $linhas[$numero] = array_replace(array_fill(0, $max + 1, null), $linha);
            }
        }

        return $linhas;
    }

    private function indiceColuna(string $letras): int
    {
        $indice = 0;
        foreach (str_split(strtoupper($letras)) as $letra) {
            $indice = $indice * 26 + (ord($letra) - 64);
        }

        return $indice - 1;
    }

    private function linhasCsv(string $caminho): array
    {
        $conteudo = file_get_contents($caminho);
        if (!mb_check_encoding($conteudo, 'UTF-8')) {
            $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'Windows-1252');
        }
        $conteudo = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo);

        $primeira = strtok($conteudo, "\n");
        $separador = substr_count((string) $primeira, ';') >= substr_count((string) $primeira, ',') ? ';' : ',';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $conteudo);
        rewind($handle);

        $linhas = [];
        while (($linha = fgetcsv($handle, 0, $separador)) !== false) {
            $linhas[] = $linha;
        }
        fclose($handle);

        return $linhas;
    }

    private function xml(string $conteudo): SimpleXMLElement
    {
        // Sem entidades externas: o arquivo vem de fora
        $xml = simplexml_load_string($conteudo, SimpleXMLElement::class, LIBXML_NONET);
        if ($xml === false) {
            throw new RuntimeException('O arquivo Excel está com o conteúdo inválido.');
        }

        return $xml;
    }
}
