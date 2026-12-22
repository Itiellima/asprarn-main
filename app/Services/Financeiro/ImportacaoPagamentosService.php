<?php

namespace App\Services\Financeiro;

use App\Helpers\DinheiroHelper;
use App\Helpers\MesReferenciaHelper;
use App\Models\Associado;
use App\Models\Pagamento;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Importação de mensalidades a partir do CSV (desconto em folha).
 * Passo 1, ler(): lê a planilha para conferência na tela.
 * Passo 2, importar(): grava os pagamentos; linhas inválidas viram falhas e não cancelam o lote.
 */
class ImportacaoPagamentosService
{
    // Nomes de coluna aceitos no CSV além dos oficiais (cpf, valor, mes_referencia)
    private const ALIASES_CSV = [
        'mes' => 'mes_referencia',
        'referencia' => 'mes_referencia',
        'mes_de_referencia' => 'mes_referencia',
        'competencia' => 'mes_referencia',
        'valor_pago' => 'valor',
    ];

    /**
     * Linhas do CSV como arrays [coluna => valor], ou null se não achar o cabeçalho
     * (a primeira linha com a coluna "cpf", nas 5 primeiras).
     */
    public function ler(string $conteudo): ?array
    {
        // Excel no Windows salva CSV em ANSI (Windows-1252): converte para UTF-8 para não perder acentos
        if (!mb_check_encoding($conteudo, 'UTF-8')) {
            $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'Windows-1252');
        }

        // Remove o BOM do UTF-8, se houver
        $conteudo = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo);

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $conteudo);
        rewind($handle);

        $linhas = [];
        $cabecalho = null;
        $linhasLidas = 0;

        while (($linha = fgetcsv($handle, 0, ';')) !== false) {
            $linhasLidas++;

            if (empty(array_filter($linha, fn ($valor) => trim((string) $valor) !== ''))) {
                continue;
            }

            // O cabeçalho é a primeira linha que tem a coluna "cpf" (pode haver um título antes)
            if ($cabecalho === null) {
                $colunas = array_map(fn ($item) => $this->normalizarColuna($item), $linha);

                if (in_array('cpf', $colunas, true)) {
                    $cabecalho = $colunas;
                } elseif ($linhasLidas >= 5) {
                    break;
                }

                continue;
            }

            // Ignora colunas vazias no fim da linha (comum em exportações do Excel)
            $linha = array_slice(array_pad($linha, count($cabecalho), ''), 0, count($cabecalho));

            $registro = array_combine($cabecalho, array_map('trim', $linha));
            unset($registro['']);

            $linhas[] = $registro;
        }

        fclose($handle);

        return $cabecalho === null ? null : $linhas;
    }

    /**
     * Grava as mensalidades do lote numa transação. Erro inesperado desfaz o lote inteiro
     * (a exceção sobe para o controller).
     *
     * @return array{sucesso: int, falhas: array<int, array{cpf: string, nome: string, motivo: string}>}
     */
    public function importar(array $linhas, User $usuario, string $dataPagamento, ?string $observacao): array
    {
        // Mês já enviado ao Conselho Fiscal: recusa o lote inteiro (DomainException com a mensagem)
        app(LancamentoService::class)->exigirMesAberto($dataPagamento);

        $sucesso = 0;
        $falhas = [];

        DB::transaction(function () use ($linhas, $usuario, $dataPagamento, $observacao, &$sucesso, &$falhas) {
            foreach ($linhas as $linha) {
                $linha = is_array($linha) ? $linha : [];
                $cpf = $this->normalizarCpf($linha['cpf'] ?? '');
                $motivo = $this->gravarLinha($linha, $cpf, $usuario, $dataPagamento, $observacao);

                if ($motivo === null) {
                    $sucesso++;
                } else {
                    $falhas[] = ['cpf' => $cpf, 'nome' => $linha['nome'] ?? 'N/A', 'motivo' => $motivo];
                }
            }
        });

        return ['sucesso' => $sucesso, 'falhas' => $falhas];
    }

    /** Grava uma linha; devolve o motivo da falha ou null se gravou */
    private function gravarLinha(array $linha, string $cpf, User $usuario, string $dataPagamento, ?string $observacao): ?string
    {
        if (!isset($linha['cpf'], $linha['valor'], $linha['mes_referencia'])) {
            return 'Linha incompleta (faltam cpf, valor ou mes_referencia)';
        }

        $associado = $cpf ? Associado::where('cpf', $cpf)->first() : null;

        if (!$associado) {
            return 'Associado não encontrado';
        }

        $valor = DinheiroHelper::paraDecimal($linha['valor']);

        if ($valor === null || (float) $valor <= 0) {
            return 'Valor inválido';
        }

        $mesReferencia = MesReferenciaHelper::paraData($linha['mes_referencia']);

        if (!$mesReferencia) {
            return 'Mês de referência inválido (use mm/aaaa)';
        }

        if (Pagamento::existeNoMes($associado->id, 'mensalidade', $mesReferencia)) {
            return 'Pagamento já registrado para este mês de referência';
        }

        Pagamento::create([
            'associado_id' => $associado->id,
            'user_id' => $usuario->id,
            'valor' => $valor,
            'mes_referencia' => $mesReferencia,
            'data_pagamento' => $dataPagamento,
            'metodo_pagamento' => 'desconto_em_folha',
            'tipo' => 'mensalidade',
            'status' => 'pago',
            'origem' => 'importacao_csv',
            'observacao' => $observacao ?: null,
            'associado_nome' => $associado->nome,
            'associado_cpf' => $associado->cpf,
        ]);

        return null;
    }

    // Só dígitos; recupera o zero à esquerda que o Excel remove ("1234567890" → "01234567890")
    private function normalizarCpf($cpf): string
    {
        $cpf = preg_replace('/\D/', '', (string) $cpf);

        return $cpf === '' ? '' : str_pad($cpf, 11, '0', STR_PAD_LEFT);
    }

    // "Mês de Referência" → "mes_de_referencia" → "mes_referencia"
    private function normalizarColuna($coluna): string
    {
        $coluna = (string) Str::of((string) $coluna)->ascii()->lower()->trim()->replaceMatches('/[\s\-]+/', '_');

        return self::ALIASES_CSV[$coluna] ?? $coluna;
    }
}
