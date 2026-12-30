<?php

namespace App\Services\Financeiro;

use App\Models\FinanceiroCategoria;
use App\Models\FinanceiroContaBancaria;
use App\Support\PlanilhaXlsx;

/**
 * Modelo em Excel para importar lançamentos (Financeiro → Exportar / importar). A aba "Lançamentos" vem vazia,
 * com listas para escolher; o exemplo fica em outra aba, para não ser importado por engano.
 */
class ModeloPlanilhaLancamentos
{
    public const COLUNAS = ['Data', 'Descrição', 'Valor', 'Tipo', 'Categoria', 'Conta', 'Situação', 'Vencimento'];

    private const LARGURAS = [13, 45, 13, 12, 34, 28, 13, 13];

    public function __construct(private PlanilhaXlsx $xlsx)
    {
    }

    public function gerar(): string
    {
        $categorias = FinanceiroCategoria::orderByDesc('tipo')->orderBy('nome')->get(['nome', 'tipo']);
        $contas = FinanceiroContaBancaria::orderBy('nome')->pluck('nome');
        $listas = [];
        for ($i = 0; $i < max($categorias->count(), $contas->count()); $i++) {
            $listas[] = [$categorias[$i]->nome ?? null, $categorias[$i]->tipo ?? null, $contas[$i] ?? null];
        }

        // Categoria e conta aceitam outro nome (a importação avisa); tipo e situação, só os da lista
        $escolhas = ['D' => ['formula' => '"receita,despesa"', 'livre' => false], 'G' => ['formula' => '"pago,pendente"', 'livre' => false]];
        if ($categorias->isNotEmpty()) {
            $escolhas['E'] = ['formula' => "'Categorias e contas'!\$A\$2:\$A\$" . ($categorias->count() + 1), 'livre' => true];
        }
        if ($contas->isNotEmpty()) {
            $escolhas['F'] = ['formula' => "'Categorias e contas'!\$C\$2:\$C\$" . ($contas->count() + 1), 'livre' => true];
        }
        $ano = now()->year;
        $conta = $contas->first() ?? 'Nome da conta';

        return $this->xlsx->gerar([
            'Lançamentos' => [self::COLUNAS, [], ['larguras' => self::LARGURAS, 'listas' => $escolhas]],
            'Exemplo' => [self::COLUNAS, [
                ["05/01/{$ano}", 'Material de escritório', 89.90, 'despesa', 'Material de Escritório', $conta, 'pago', null],
                ["10/01/{$ano}", 'Doação recebida', 500.00, 'receita', 'Doação', $conta, 'pago', null],
                ["15/01/{$ano}", 'Conta de energia', 320.00, 'despesa', 'Luz', $conta, 'pendente', "20/01/{$ano}"],
            ], ['larguras' => self::LARGURAS]],
            'Como preencher' => [['Coluna', 'Obrigatória', 'O que colocar'], [
                ['Data', 'sim', 'Dia do pagamento ou do lançamento: dd/mm/aaaa.'],
                ['Descrição', 'sim', 'O que foi pago ou recebido (até 250 letras).'],
                ['Valor', 'sim', 'Com vírgula nos centavos: 1.234,56.'],
                ['Tipo', 'não', 'receita ou despesa. Sem ele, valor negativo vira despesa e positivo vira receita.'],
                ['Categoria', 'não', 'Escolha na lista. Um nome que não existe cria uma categoria nova.'],
                ['Conta', 'não', 'Escolha na lista. Sem ela, dá para escolher a conta na prévia.'],
                ['Situação', 'não', 'pago ou pendente. Vazio entra como pago.'],
                ['Vencimento', 'não', 'Para os pendentes: dd/mm/aaaa.'],
                [null, null, null],
                ['Atenção', null, 'Preencha a aba "Lançamentos"; a aba "Exemplo" não é importada.'],
                [null, null, 'Não mude os nomes das colunas. Até ' . ImportacaoExtratoService::MAX_LINHAS . ' lançamentos por arquivo.'],
                [null, null, 'Nada é gravado ao enviar: primeiro aparece uma prévia para conferir.'],
            ], ['larguras' => [16, 13, 85]]],
            'Categorias e contas' => [['Categoria', 'Tipo da categoria', 'Conta'], $listas, ['larguras' => [36, 18, 36]]],
        ]);
    }
}
