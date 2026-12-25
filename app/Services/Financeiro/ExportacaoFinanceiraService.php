<?php

namespace App\Services\Financeiro;

use App\Models\Cobranca;
use App\Models\FinanceiroContaBancaria;
use App\Models\FinanceiroLancamento;
use App\Models\FolhaConsignacao;
use App\Support\Ofx;
use App\Support\PlanilhaXlsx;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use ZipArchive;

/**
 * Exportações para o contador: Excel, CSV, OFX e relatório para imprimir/salvar em PDF,
 * e o "pacote do mês" (zip com tudo). Sem CPF; nomes de associados só se a ASPRA permitir.
 */
class ExportacaoFinanceiraService
{
    public function __construct(private RelatorioFinanceiroService $relatorio)
    {
    }

    public function lancamentos(Carbon $de, Carbon $ate, ?int $contaId, bool $comNomes, bool $soPagos = false): Collection
    {
        return FinanceiroLancamento::with(['conta'])
            ->where(fn ($q) => $q->whereBetween('data_pagamento', [$de->toDateString(), $ate->toDateString()])
                ->when(!$soPagos, fn ($q) => $q->orWhere(fn ($q) => $q->whereNull('data_pagamento')
                    ->whereBetween(\Illuminate\Support\Facades\DB::raw('coalesce(data_vencimento, data_lancamento)'), [$de->toDateString(), $ate->toDateString()]))))
            ->when($soPagos, fn ($q) => $q->where('situacao', 'pago'))
            ->where('situacao', '!=', 'cancelado')
            ->when($contaId, fn ($q) => $q->where('conta_id', $contaId))
            ->orderByRaw('coalesce(data_pagamento, data_vencimento, data_lancamento)')->orderBy('id')->get()
            ->map(fn ($l) => [
                'id' => $l->id, 'tipo' => $l->tipo, 'situacao' => $l->situacao,
                'data' => ($l->data_pagamento ?? $l->data_vencimento ?? $l->data_lancamento)?->toDateString(),
                'vencimento' => $l->data_vencimento?->toDateString(), 'pagamento' => $l->data_pagamento?->toDateString(),
                'categoria' => $l->categoria_nome ?? '—', 'conta' => $l->conta?->nome, 'conta_id' => $l->conta_id,
                'descricao' => $this->descricao($l, $comNomes), 'valor' => (float) $l->valor,
                'origem' => $l->origem,
            ]);
    }

    /** Receita de mensalidade leva o nome do associado: sem permissão, fica só "Mensalidade 03/2027" */
    public function descricao(FinanceiroLancamento $l, bool $comNomes): string
    {
        $d = (string) $l->descricao;
        if (!$comNomes && $l->origem === FinanceiroLancamento::ORIGEM_PAGAMENTO) {
            $d = preg_replace('/\s+-\s+.*$/u', '', $d) . ' (associado)';
        }

        return $d;
    }

    public function xlsx(Carbon $de, Carbon $ate, ?int $contaId, bool $comNomes): string
    {
        $lanc = $this->lancamentos($de, $ate, $contaId, $comNomes);
        $fmt = fn ($d) => $d ? Carbon::parse($d)->format('d/m/Y') : '';
        $resumo = $this->relatorio->resumo($de, $ate);
        $porCategoria = $lanc->where('situacao', 'pago')->groupBy(fn ($l) => $l['tipo'] . '|' . $l['categoria'])
            ->map(fn ($g, $k) => [explode('|', $k)[0] === 'receita' ? 'Receita' : 'Despesa', explode('|', $k)[1], count($g), round($g->sum('valor'), 2)])->values();

        $abas = [
            'Lançamentos' => [['Data', 'Tipo', 'Situação', 'Vencimento', 'Pagamento', 'Categoria', 'Conta', 'Descrição', 'Valor (R$)', 'Nº no sistema'],
                $lanc->map(fn ($l) => [$fmt($l['data']), $l['tipo'] === 'receita' ? 'Receita' : 'Despesa', $l['situacao'], $fmt($l['vencimento']), $fmt($l['pagamento']),
                    $l['categoria'], $l['conta'] ?? '', $l['descricao'], $l['tipo'] === 'receita' ? $l['valor'] : -$l['valor'], $l['id']])->all()],
            'Por categoria (pagos)' => [['Tipo', 'Categoria', 'Quantidade', 'Total (R$)'], $porCategoria->all()],
            'Resumo' => [['Item', 'Valor (R$)'], [
                ['Período', $de->format('d/m/Y') . ' a ' . $ate->format('d/m/Y')],
                ['Receitas recebidas', (float) ($resumo['receitas'] ?? $lanc->where('tipo', 'receita')->where('situacao', 'pago')->sum('valor'))],
                ['Despesas pagas', (float) ($resumo['despesas'] ?? $lanc->where('tipo', 'despesa')->where('situacao', 'pago')->sum('valor'))],
                ['Gerado em', now()->format('d/m/Y H:i')],
            ]],
            'Cobranças recebidas' => [['Nº', 'Tipo', 'Descrição', 'Associado', 'Vencimento', 'Pago em', 'Forma', 'Valor pago (R$)'],
                Cobranca::with(['tipo', 'associado'])->where('status', 'paga')->whereBetween('pago_em', [$de->toDateString(), $ate->toDateString()])->orderBy('pago_em')->get()
                    ->map(fn ($c) => [$c->numero, $c->tipo?->nome, $c->descricao, $comNomes ? $c->associado?->nome : '(associado)', $c->vencimento->format('d/m/Y'),
                        $c->pago_em?->format('d/m/Y'), $c->forma_pagamento, (float) $c->valor_pago])->all()],
            'Folhas do governo' => [['Competência', 'Situação', 'Descontos', 'Bruto (R$)', 'Retenção (R$)', 'Líquido (R$)', 'Crédito em'],
                FolhaConsignacao::whereBetween('competencia', [$de->copy()->startOfMonth()->toDateString(), $ate->toDateString()])->orderBy('competencia')->get()
                    ->map(fn ($f) => [Carbon::parse($f->competencia)->format('m/Y'), $f->status, (int) $f->qtd_descontos, (float) $f->valor_bruto, (float) $f->valor_retencao,
                        (float) $f->valor_liquido, $f->data_credito ? Carbon::parse($f->data_credito)->format('d/m/Y') : ''])->all()],
        ];

        return app(PlanilhaXlsx::class)->gerar($abas);
    }

    public function csv(Carbon $de, Carbon $ate, ?int $contaId, bool $comNomes): string
    {
        $linhas = ["\xEF\xBB\xBF" . 'Data;Tipo;Situação;Categoria;Conta;Descrição;Valor'];
        foreach ($this->lancamentos($de, $ate, $contaId, $comNomes) as $l) {
            $linhas[] = implode(';', array_map(fn ($v) => '"' . str_replace('"', '""', (string) $v) . '"', [
                $l['data'] ? Carbon::parse($l['data'])->format('d/m/Y') : '', $l['tipo'], $l['situacao'], $l['categoria'], $l['conta'], $l['descricao'],
                number_format($l['tipo'] === 'receita' ? $l['valor'] : -$l['valor'], 2, ',', ''),
            ]));
        }

        return implode("\r\n", $linhas);
    }

    /** OFX dos lançamentos pagos de uma conta (ou de todas) */
    public function ofx(Carbon $de, Carbon $ate, ?int $contaId, bool $comNomes): string
    {
        $conta = $contaId ? FinanceiroContaBancaria::find($contaId) : null;
        $mov = $this->lancamentos($de, $ate, $contaId, $comNomes, true)->map(fn ($l) => [
            'id' => 'ASPRA-L' . $l['id'], 'data' => $l['pagamento'] ?? $l['data'],
            'valor' => $l['tipo'] === 'receita' ? $l['valor'] : -$l['valor'], 'descricao' => $l['categoria'] . ' – ' . $l['descricao'],
        ])->all();

        return app(Ofx::class)->gerar($mov, $de, $ate, $conta?->banco, $conta?->agencia, $conta?->conta);
    }

    /** Pacote do mês: Excel + CSV + OFX por conta + relatório em HTML para imprimir/salvar em PDF */
    public function pacote(Carbon $de, Carbon $ate, bool $comNomes, string $htmlRelatorio): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pac');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $sufixo = $de->format('Y-m') . ($de->format('Y-m') !== $ate->format('Y-m') ? '_a_' . $ate->format('Y-m') : '');
        $zip->addFromString("ASPRA_financeiro_{$sufixo}.xlsx", $this->xlsx($de, $ate, null, $comNomes));
        $zip->addFromString("ASPRA_lancamentos_{$sufixo}.csv", $this->csv($de, $ate, null, $comNomes));
        foreach (FinanceiroContaBancaria::orderBy('nome')->get() as $c) {
            $zip->addFromString('OFX/' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $c->nome) . "_{$sufixo}.ofx", $this->ofx($de, $ate, $c->id, $comNomes));
        }
        $zip->addFromString("ASPRA_relatorio_{$sufixo}.html", $htmlRelatorio);
        $zip->addFromString('LEIA-ME.txt', "Pacote do financeiro da ASPRA PM/RN – {$de->format('d/m/Y')} a {$ate->format('d/m/Y')}\r\n\r\n"
            . "- .xlsx: lançamentos, totais por categoria, resumo, cobranças recebidas e folhas do governo (abre no Excel).\r\n"
            . "- .csv: lançamentos separados por ponto e vírgula.\r\n- OFX/: um arquivo por conta bancária, com os lançamentos pagos (importa no sistema contábil).\r\n"
            . "- relatório .html: abra no navegador e use Imprimir > Salvar como PDF.\r\nGerado em " . now()->format('d/m/Y H:i') . ".\r\n");
        $zip->close();
        $conteudo = file_get_contents($tmp);
        @unlink($tmp);

        return $conteudo;
    }
}
