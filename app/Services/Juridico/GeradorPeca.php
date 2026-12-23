<?php

namespace App\Services\Juridico;

use App\Models\Associado;
use App\Models\Juridico\Caso;
use App\Models\User;
use Carbon\Carbon;
use RuntimeException;
use ZipArchive;

/**
 * Preenche um modelo em Word (.docx) com os dados do associado, do caso e do advogado.
 *
 * Os campos no modelo são escritos assim: ${associado.nome}, ${associado.cpf}, ${caso.processo}...
 * O Word costuma partir o texto de um campo em vários pedaços (runs) dentro do XML;
 * o gerador junta esses pedaços antes de trocar, sem mexer na formatação do resto do documento.
 * Sem biblioteca externa: o .docx é um zip com XML.
 */
class GeradorPeca
{
    /** Campos disponíveis, com a explicação que aparece na tela de modelos */
    public const CAMPOS = [
        'associado.nome' => 'Nome completo',
        'associado.nome_maiusculo' => 'Nome completo em MAIÚSCULAS',
        'associado.cpf' => 'CPF (000.000.000-00)',
        'associado.rg' => 'RG',
        'associado.org_expedidor' => 'Órgão expedidor do RG',
        'associado.dt_nasc' => 'Data de nascimento',
        'associado.estado_civil' => 'Estado civil',
        'associado.nome_mae' => 'Nome da mãe',
        'associado.nome_pai' => 'Nome do pai',
        'associado.graduacao' => 'Posto ou graduação',
        'associado.nome_guerra' => 'Nome de guerra',
        'associado.matricula' => 'Matrícula',
        'associado.nmr_praca' => 'Número de praça',
        'associado.opm' => 'OPM (lotação)',
        'associado.situacao' => 'Situação no cadastro (etiquetas, ou desfiliado)',
        'associado.endereco' => 'Endereço completo',
        'associado.logradouro' => 'Rua/avenida',
        'associado.numero' => 'Número da casa',
        'associado.bairro' => 'Bairro',
        'associado.cidade' => 'Cidade',
        'associado.uf' => 'UF',
        'associado.cep' => 'CEP',
        'associado.celular' => 'Celular',
        'associado.email' => 'E-mail',
        'associados.lista' => 'Todos os associados do caso (nome e CPF), separados por ponto e vírgula',
        'caso.numero' => 'Número do caso no jurídico',
        'caso.titulo' => 'Título do caso',
        'caso.processo' => 'Número do processo (CNJ)',
        'caso.orgao' => 'Vara / juízo / órgão',
        'caso.processo_origem' => 'Número do processo da ação coletiva (nas execuções individuais)',
        'advogado.nome' => 'Nome do advogado responsável',
        'advogado.oab' => 'OAB do advogado responsável',
        'data.hoje' => 'Data de hoje (21/12/2026)',
        'data.extenso' => 'Data por extenso (21 de dezembro de 2026)',
        'data.local_extenso' => 'Natal/RN, 21 de dezembro de 2026',
    ];

    private const MESES = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    /** Campos usados num modelo (para mostrar e conferir ao cadastrar) */
    public function camposDoModelo(string $caminhoDocx): array
    {
        $campos = [];
        foreach ($this->partesComTexto($caminhoDocx) as $xml) {
            preg_match_all('/\$\{([a-z_.]+)\}/i', $this->juntarCampos($xml), $m);
            $campos = array_merge($campos, $m[1]);
        }

        return array_values(array_unique($campos));
    }

    /**
     * Gera o .docx preenchido. Devolve o conteúdo e a lista de campos que ficaram sem dado
     * (eles saem como "________" no documento, para o advogado completar).
     *
     * @return array{conteudo: string, faltando: string[], desconhecidos: string[]}
     */
    public function gerar(string $caminhoModelo, Caso $caso, ?Associado $associado, ?User $advogado, ?Carbon $data = null): array
    {
        $valores = $this->valores($caso, $associado, $advogado, $data ?? now());
        $faltando = [];
        $desconhecidos = [];

        $tmp = tempnam(sys_get_temp_dir(), 'peca');
        copy($caminhoModelo, $tmp);

        $zip = new ZipArchive();
        if ($zip->open($tmp) !== true) {
            throw new RuntimeException('Não consegui abrir o modelo. Confira se é um arquivo .docx válido.');
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nome = $zip->getNameIndex($i);
                if (!$this->temTexto($nome)) {
                    continue;
                }
                $xml = $zip->getFromIndex($i);
                $novo = preg_replace_callback('/\$\{([a-z_.]+)\}/i', function ($m) use ($valores, &$faltando, &$desconhecidos) {
                    $chave = strtolower($m[1]);
                    if (!array_key_exists($chave, $valores)) {
                        $desconhecidos[] = $chave;

                        return $m[0];
                    }
                    if ($valores[$chave] === null || $valores[$chave] === '') {
                        $faltando[] = $chave;

                        return '________';
                    }

                    return htmlspecialchars($valores[$chave], ENT_XML1 | ENT_QUOTES, 'UTF-8');
                }, $this->juntarCampos($xml));

                if ($novo !== $xml) {
                    $zip->addFromString($nome, $novo);
                }
            }
        } finally {
            $zip->close();
        }

        $conteudo = file_get_contents($tmp);
        @unlink($tmp);

        return ['conteudo' => $conteudo, 'faltando' => array_values(array_unique($faltando)), 'desconhecidos' => array_values(array_unique($desconhecidos))];
    }

    public function valores(Caso $caso, ?Associado $a, ?User $adv, Carbon $data): array
    {
        $a?->loadMissing('endereco', 'contato', 'situacoes');
        $caso->loadMissing('associados', 'casoPai');
        $e = $a?->endereco;
        $extenso = $data->day . ' de ' . self::MESES[$data->month] . ' de ' . $data->year;

        return [
            'associado.nome' => $a?->nome,
            'associado.nome_maiusculo' => $a ? mb_strtoupper($a->nome) : null,
            'associado.cpf' => $a?->cpfFormatado(),
            'associado.rg' => $a?->rg,
            'associado.org_expedidor' => $a?->org_expedidor,
            'associado.dt_nasc' => $a?->dt_nasc?->format('d/m/Y'),
            'associado.estado_civil' => $a?->estado_civil ? mb_strtolower($a->estado_civil) : null,
            'associado.nome_mae' => $a?->nome_mae,
            'associado.nome_pai' => $a?->nome_pai,
            'associado.graduacao' => $a?->graduacao,
            'associado.nome_guerra' => $a?->nome_guerra,
            'associado.matricula' => $a?->matricula,
            'associado.nmr_praca' => $a?->nmr_praca,
            'associado.opm' => $a?->opm,
            'associado.situacao' => $a?->situacaoDescricao(),
            'associado.endereco' => $a?->enderecoCompleto(),
            'associado.logradouro' => $e?->logradouro,
            'associado.numero' => $e?->nmr,
            'associado.bairro' => $e?->bairro,
            'associado.cidade' => $e?->cidade,
            'associado.uf' => $e?->uf,
            'associado.cep' => $e?->cep,
            'associado.celular' => $a?->contato?->tel_celular,
            'associado.email' => $a?->contato?->email,
            'associados.lista' => $caso->associados->map(fn ($x) => "{$x->nome}, CPF {$x->cpfFormatado()}")->join('; ') ?: null,
            'caso.numero' => $caso->numero,
            'caso.titulo' => $caso->titulo,
            'caso.processo' => $caso->numero_processo,
            'caso.orgao' => $caso->orgao,
            'caso.processo_origem' => $caso->casoPai?->numero_processo,
            'advogado.nome' => $adv?->name,
            'advogado.oab' => $adv?->oabFormatada(),
            'data.hoje' => $data->format('d/m/Y'),
            'data.extenso' => $extenso,
            'data.local_extenso' => "Natal/RN, {$extenso}",
        ];
    }

    /**
     * Junta os pedaços de um campo partido pelo Word: em "${asso</w:t></w:r><w:r><w:t>ciado.nome}"
     * tira as marcas XML de dentro do campo. As marcas entre os pedaços sempre fecham e reabrem
     * um trecho de texto, então tirá-las mantém o XML válido.
     */
    public function juntarCampos(string $xml): string
    {
        return preg_replace_callback('/\$(?:<[^>]+>)*\{(?:<[^>]+>|[^}<])*\}/u', fn ($m) => preg_replace('/<[^>]+>/', '', $m[0]), $xml);
    }

    private function temTexto(string $nome): bool
    {
        return (bool) preg_match('#^word/(document|header\d*|footer\d*|footnotes|endnotes)\.xml$#', $nome);
    }

    private function partesComTexto(string $caminho): array
    {
        $zip = new ZipArchive();
        if ($zip->open($caminho) !== true) {
            throw new RuntimeException('Arquivo .docx inválido.');
        }
        $partes = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if ($this->temTexto($zip->getNameIndex($i))) {
                $partes[] = $zip->getFromIndex($i);
            }
        }
        $zip->close();

        return $partes;
    }
}
