<?php

namespace App\Services\Consignacao;

use App\Models\Associado;
use App\Models\FinanceiroCategoria;
use App\Models\FinanceiroLancamento;
use App\Models\FolhaConsignacao;
use App\Models\FolhaConsignacaoItem;
use App\Models\Pagamento;
use App\Models\User;
use App\Support\LeitorPlanilha;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Folha de consignações do Governo do RN (planilhas do Consig).
 *
 * 1. importar(): lê a planilha detalhada (e, se vier, o resumo por secretaria) e guarda
 *    tudo "em conferência", ligando cada desconto ao associado pelo CPF.
 * 2. conciliacao(): compara com o cadastro e com a folha do mês anterior
 *    (quem não tem cadastro, quem saiu da folha, desfiliado ainda descontado...).
 * 3. confirmar(): gera os pagamentos de cada associado e lança no financeiro
 *    a receita bruta, a retenção do governo e as consignações sem cadastro.
 */
class FolhaConsignacaoService
{
    public const ORIGEM = 'folha_consignacao';

    /** Desconto até este valor é simbólico: usado para bloquear o desconto no Consig (ex.: R$ 1,00) */
    public const VALOR_SIMBOLICO_MAX = 5.00;

    public function __construct(private LeitorPlanilha $leitor)
    {
    }

    /**
     * @return array{folha: FolhaConsignacao, avisos: string[]}
     */
    public function importar(UploadedFile $detalhada, ?UploadedFile $resumo, User $usuario, ?string $observacao = null): array
    {
        $hash = hash_file('sha256', $detalhada->getRealPath());

        $repetida = FolhaConsignacao::where('arquivo_hash', $hash)->where('status', '!=', FolhaConsignacao::CANCELADA)->first();
        if ($repetida) {
            throw new DomainException("Esta planilha já foi importada (folha de {$repetida->competenciaDescricao()}).");
        }

        $linhas = $this->leitor->ler($detalhada->getRealPath(), $detalhada->getClientOriginalName(), ['cpf', 'valor']);
        $itens = $this->normalizarItens($linhas);

        if ($itens->isEmpty()) {
            throw new DomainException('A planilha não tem nenhum desconto.');
        }

        $competencias = $itens->pluck('competencia')->filter()->unique();
        if ($competencias->count() !== 1) {
            throw new DomainException('Não foi possível identificar um único mês de referência na planilha (coluna mes_referencia).');
        }
        $competencia = Carbon::parse($competencias->first())->startOfMonth();

        $existente = FolhaConsignacao::whereDate('competencia', $competencia->toDateString())
            ->whereIn('status', [FolhaConsignacao::CONFERENCIA, FolhaConsignacao::CONFIRMADA])
            ->first();
        if ($existente) {
            throw new DomainException($existente->status === FolhaConsignacao::CONFIRMADA
                ? "A folha de {$existente->competenciaDescricao()} já foi confirmada."
                : "Já existe uma folha de {$existente->competenciaDescricao()} em conferência. Confirme ou cancele aquela antes de importar de novo.");
        }

        $secretarias = $resumo ? $this->lerResumo($resumo) : collect();
        $avisos = [];

        $bruto = round($itens->sum('valor'), 2);
        $retencao = $secretarias->isNotEmpty() ? round($secretarias->sum('retencao'), 2) : null;
        $liquido = $secretarias->isNotEmpty() ? round($secretarias->sum('liquido'), 2) : null;

        if ($secretarias->isNotEmpty() && abs($secretarias->sum('total') - $bruto) > 0.05) {
            $avisos[] = 'O total do resumo por secretaria (R$ ' . number_format($secretarias->sum('total'), 2, ',', '.')
                . ') é diferente do total da planilha detalhada (R$ ' . number_format($bruto, 2, ',', '.') . '). Confira os arquivos.';
        }

        if ($secretarias->isEmpty()) {
            $avisos[] = 'Sem o resumo por secretaria, a retenção do governo não foi informada. Você pode informá-la na confirmação.';
        }

        $folha = DB::transaction(function () use ($itens, $secretarias, $competencia, $detalhada, $resumo, $hash, $bruto, $retencao, $liquido, $usuario, $observacao) {
            $folha = FolhaConsignacao::create([
                'competencia' => $competencia->toDateString(),
                'arquivo_nome' => mb_substr($detalhada->getClientOriginalName(), 0, 255),
                'arquivo_hash' => $hash,
                'resumo_nome' => $resumo ? mb_substr($resumo->getClientOriginalName(), 0, 255) : null,
                'qtd_descontos' => $itens->count(),
                'qtd_cpfs' => $itens->pluck('cpf')->unique()->count(),
                'valor_bruto' => $bruto,
                'valor_retencao' => $retencao,
                'valor_liquido' => $liquido,
                'observacao' => $observacao,
                'importado_por' => $usuario->id,
            ]);

            // Liga ao associado pelo CPF (todas as regionais). Há cadastros antigos com o CPF
            // gravado com pontos e traço: compara só os números, como vêm na folha.
            $associados = Associado::withoutGlobalScope('regional')
                ->whereNotNull('cpf')
                ->get(['id', 'cpf'])
                ->mapWithKeys(fn ($a) => [$this->cpf($a->cpf) => $a->id]);

            $agora = now();
            foreach ($itens->chunk(500) as $lote) {
                FolhaConsignacaoItem::insert($lote->map(fn ($i) => [
                    'folha_id' => $folha->id,
                    'associado_id' => $associados[$i['cpf']] ?? null,
                    'nome' => $i['nome'], 'cpf' => $i['cpf'], 'matricula' => $i['matricula'],
                    'vinculo' => $i['vinculo'], 'pensao' => $i['pensao'], 'situacao_folha' => $i['situacao_folha'],
                    'secretaria' => $i['secretaria'], 'empresa' => $i['empresa'], 'especie' => $i['especie'],
                    'valor' => $i['valor'], 'numfolha' => $i['numfolha'], 'tipofolha' => $i['tipofolha'],
                    'contrato' => $i['contrato'], 'created_at' => $agora, 'updated_at' => $agora,
                ])->values()->all());
            }

            foreach ($secretarias as $s) {
                $folha->secretarias()->create($s);
            }

            return $folha;
        });

        return ['folha' => $folha, 'avisos' => $avisos];
    }

    /** Comparação da folha com o cadastro e com a folha anterior */
    public function conciliacao(FolhaConsignacao $folha): array
    {
        $itens = $folha->itens()->with('associado:id,nome,cpf,regional_id')->get();
        $cpfsFolha = $itens->pluck('cpf')->unique();

        $anterior = FolhaConsignacao::where('status', FolhaConsignacao::CONFIRMADA)
            ->whereDate('competencia', '<', $folha->competencia->toDateString())
            ->orderByDesc('competencia')
            ->first();

        $cpfsAnterior = $anterior ? $anterior->itens()->pluck('cpf')->unique() : collect();

        $mensalidades = $itens->filter(fn ($i) => $this->tipoPagamento($i->especie) === 'mensalidade');
        $valorPadrao = $mensalidades->countBy(fn ($i) => (string) $i->valor)->sortDesc()->keys()->first();

        // O valor da mensalidade depende da categoria do associado: compara com o plano em vigor de cada um
        $precoPlano = \App\Models\Plano::vinculosEmVigor()
            ->join('planos', 'planos.id', '=', 'associado_plano.plano_id')
            ->whereIn('associado_plano.associado_id', $itens->pluck('associado_id')->filter()->unique())
            ->where('planos.preco', '>', 0)
            ->orderBy('associado_plano.data_inicio')
            ->pluck('planos.preco', 'associado_plano.associado_id');

        $porCpf = $mensalidades->groupBy('cpf')->map(fn ($g) => [
            'item' => $g->first(),
            'valor' => round((float) $g->sum('valor'), 2),
            'esperado' => $g->first()->associado_id && isset($precoPlano[$g->first()->associado_id])
                ? round((float) $precoPlano[$g->first()->associado_id], 2) : null,
        ]);

        // Sem plano cadastrado: referência é o valor mais comum da própria folha (o plano básico).
        // Vem da folha do mês, então acompanha o reajuste sozinho. Só acusa quem paga MENOS que ela:
        // quem paga mais está num plano mais caro.
        $referencia = $porCpf->filter(fn ($x) => $x['valor'] > self::VALOR_SIMBOLICO_MAX)
            ->countBy(fn ($x) => number_format($x['valor'], 2, '.', ''))
            ->sortDesc()->keys()->first();
        $referencia = $referencia !== null ? (float) $referencia : null;

        $valorDiferente = $porCpf->filter(function ($x) use ($referencia) {
            if ($x['valor'] <= self::VALOR_SIMBOLICO_MAX) {
                return false; // simbólico tem lista própria
            }
            if ($x['esperado'] !== null) {
                return abs($x['valor'] - $x['esperado']) > 0.009;
            }

            return $x['item']->associado_id && $referencia !== null && $x['valor'] < $referencia - 0.009;
        })->map(fn ($x) => $x + ['pelo_plano' => $x['esperado'] !== null])
            ->map(fn ($x) => $x['pelo_plano'] ? $x : array_merge($x, ['esperado' => $referencia]))
            ->sortBy(fn ($x) => $x['item']->nome)->values();

        $desfiliados = Associado::withoutGlobalScope('regional')->whereNotNull('desfiliado_em')->pluck('id')->flip();

        // Quem saiu da folha desde o mês anterior: forte sinal de desfiliação no Consig
        $sairam = $cpfsAnterior->diff($cpfsFolha)->values();
        $itensSairam = $anterior
            ? $anterior->itens()->whereIn('cpf', $sairam)->with('associado:id,nome,cpf')->get()->unique('cpf')->values()
            : collect();

        // Cadastrados (e não desfiliados) que não aparecem na folha: pagam por outro meio ou deixaram de ser descontados
        // (compara só os números do CPF: há cadastros antigos com máscara)
        $naFolha = $cpfsFolha->flip();
        $foraDaFolha = Associado::withoutGlobalScope('regional')
            ->when($desfiliados->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $desfiliados->keys()))
            ->orderBy('nome')
            ->get(['id', 'nome', 'cpf', 'regional_id'])
            ->reject(fn ($a) => $naFolha->has($this->cpf($a->cpf)))
            ->values();

        return [
            'anterior' => $anterior,
            'valor_padrao' => $valorPadrao,
            'sem_cadastro' => $itens->whereNull('associado_id')->groupBy('cpf')->map(fn ($g) => [
                'item' => $g->first(), 'valor' => $g->sum('valor'), 'qtd' => $g->count(),
            ])->sortBy(fn ($x) => $x['item']->nome)->values(),
            'simbolicos' => $porCpf->filter(fn ($x) => $x['valor'] <= self::VALOR_SIMBOLICO_MAX)->sortBy(fn ($x) => $x['item']->nome)->values(),
            'valor_diferente' => $valorDiferente,
            'valor_referencia' => $referencia,
            'sem_plano' => $porCpf->filter(fn ($x) => $x['item']->associado_id && $x['esperado'] === null)->count(),
            'valores' => $porCpf->filter(fn ($x) => $x['valor'] > self::VALOR_SIMBOLICO_MAX)->countBy(fn ($x) => number_format($x['valor'], 2, '.', ''))->sortDesc(),
            'mais_de_um' => $mensalidades->groupBy('cpf')->filter(fn ($g) => $g->count() > 1)->map(fn ($g) => [
                'item' => $g->first(), 'qtd' => $g->count(), 'valor' => $g->sum('valor'),
            ])->values(),
            'desfiliados_descontados' => $itens->filter(fn ($i) => $i->associado_id && $desfiliados->has($i->associado_id))->unique('cpf')->values(),
            'sairam' => $itensSairam,
            'entraram' => $anterior ? $itens->whereNotIn('cpf', $cpfsAnterior)->unique('cpf')->values() : collect(),
            'fora_da_folha' => $foraDaFolha,
            'por_secretaria' => $folha->secretarias()->orderByDesc('total')->get(),
            'por_especie' => $itens->groupBy(fn ($i) => $i->especie ?: '—')->map(fn ($g) => ['qtd' => $g->count(), 'valor' => $g->sum('valor')]),
            'cadastrados_na_folha' => $itens->whereNotNull('associado_id')->unique('cpf')->count(),
        ];
    }

    /**
     * Gera os pagamentos dos associados e os lançamentos do financeiro.
     *
     * @return array{pagamentos: int, ja_registrados: int, sem_cadastro: float}
     */
    public function confirmar(FolhaConsignacao $folha, User $usuario, string $dataCredito, ?int $contaId, ?float $retencaoInformada = null): array
    {
        if (!$folha->emConferencia()) {
            throw new DomainException('Esta folha não está em conferência.');
        }

        $data = Carbon::parse($dataCredito)->toDateString();

        // Data de crédito num mês já enviado ao Conselho Fiscal: o mês está fechado
        app(\App\Services\Financeiro\LancamentoService::class)->exigirMesAberto($data);

        return DB::transaction(function () use ($folha, $usuario, $data, $contaId, $retencaoInformada) {
            // Trava a folha: duas pessoas confirmando ao mesmo tempo geram uma confirmação só
            $travou = FolhaConsignacao::whereKey($folha->id)->where('status', FolhaConsignacao::CONFERENCIA)
                ->update(['status' => FolhaConsignacao::CONFIRMADA, 'confirmado_por' => $usuario->id, 'confirmado_em' => now()]);

            if ($travou !== 1) {
                throw new DomainException('Esta folha já foi confirmada ou cancelada.');
            }

            $mes = $folha->competenciaDescricao();
            $criados = 0;
            $jaRegistrados = 0;

            $grupos = $folha->itens()->whereNotNull('associado_id')->with('associado:id,nome,cpf')->get()
                ->groupBy(fn ($i) => $i->associado_id . '|' . $this->tipoPagamento($i->especie));

            foreach ($grupos as $itens) {
                $primeiro = $itens->first();
                $tipo = $this->tipoPagamento($primeiro->especie);

                if (Pagamento::existeNoMes($primeiro->associado_id, $tipo, $folha->competencia)) {
                    $jaRegistrados++;
                    continue;
                }

                $pagamento = Pagamento::create([
                    'associado_id' => $primeiro->associado_id,
                    'associado_nome' => $primeiro->associado?->nome ?? $primeiro->nome,
                    'associado_cpf' => $primeiro->associado?->cpf ?? $primeiro->cpf,
                    'user_id' => $usuario->id,
                    'valor' => round($itens->sum('valor'), 2),
                    'mes_referencia' => $folha->competencia->toDateString(),
                    'data_pagamento' => $data,
                    'metodo_pagamento' => 'desconto_em_folha',
                    'tipo' => $tipo,
                    'status' => 'pago',
                    'origem' => self::ORIGEM,
                    'observacao' => "Folha de consignações {$mes}" . ($itens->count() > 1 ? " ({$itens->count()} descontos)" : ''),
                ]);

                FolhaConsignacaoItem::whereIn('id', $itens->pluck('id'))->update(['pagamento_id' => $pagamento->id]);
                $criados++;
            }

            // Folha de antes do início do financeiro no sistema: registra só quem pagou, sem lançamentos
            if (\App\Support\InicioFinanceiro::ehHistorico($folha->competencia)) {
                $folha->forceFill(['data_credito' => $data, 'conta_id' => $contaId])->save();

                return ['pagamentos' => $criados, 'ja_registrados' => $jaRegistrados, 'sem_cadastro' => 0, 'historico' => true];
            }

            // Descontos de CPFs sem cadastro: o dinheiro entra do mesmo jeito, numa receita só
            $semCadastro = round((float) $folha->itens()->whereNull('associado_id')->sum('valor'), 2);
            if ($semCadastro > 0) {
                $qtd = $folha->itens()->whereNull('associado_id')->distinct()->count('cpf');
                $this->lancar($folha, 'receita', $semCadastro, 'Mensalidade', $data, $contaId,
                    "Consignações {$mes} - {$qtd} CPF(s) sem cadastro no sistema");
            }

            $retencao = $retencaoInformada ?? ($folha->valor_retencao !== null ? (float) $folha->valor_retencao : null);

            // Secretaria com 100% retido é repasse atrasado pelo governo: vira valor a receber, não perda.
            // (Com a retenção digitada à mão, sem o resumo, não há como separar: entra toda como retenção.)
            $atraso = $retencaoInformada === null ? $this->repasseEmAtraso($folha) : 0.0;
            $retencaoNormal = $retencao !== null ? round($retencao - $atraso, 2) : null;

            if ($retencaoNormal !== null && $retencaoNormal > 0) {
                // FUNDEB: taxa que o Governo do RN cobra para descontar as mensalidades e repassar à ASPRA (plano de contas 2.4)
                $fundeb = FinanceiroCategoria::where('tipo', 'despesa')->where(fn ($q) => $q->where('codigo', '2.4')->orWhere('nome', 'FUNDEB'))->orderByRaw("CASE WHEN codigo = '2.4' THEN 0 ELSE 1 END")->value('nome') ?? 'FUNDEB';
                $this->lancar($folha, 'despesa', $retencaoNormal, $fundeb, $data, $contaId,
                    "Retenção do governo sobre as consignações {$mes}");
            }

            if ($atraso > 0) {
                // Sai do caixa agora (não entrou) e fica a receber do governo; a tesouraria dá baixa quando chegar
                $this->lancar($folha, 'despesa', $atraso, 'Repasse retido pelo governo (em atraso)', $data, $contaId,
                    "Repasse das consignações {$mes} retido pelo governo (secretarias com 100% retido)");
                $this->lancar($folha, 'receita', $atraso, 'Repasse em atraso (Governo do RN)', $data, $contaId,
                    "Repasse em atraso das consignações {$mes} - a receber do governo", false,
                    Carbon::parse($data)->addMonthNoOverflow()->toDateString());
            }

            $folha->forceFill([
                'data_credito' => $data,
                'conta_id' => $contaId,
                'valor_retencao' => $retencao,
                'valor_repasse_atraso' => $atraso > 0 ? $atraso : null,
                'valor_liquido' => $retencao !== null ? round((float) $folha->valor_bruto - $retencao, 2) : $folha->valor_liquido,
            ])->save();

            return ['pagamentos' => $criados, 'ja_registrados' => $jaRegistrados, 'sem_cadastro' => $semCadastro, 'historico' => false];
        });
    }

    public function cancelar(FolhaConsignacao $folha): void
    {
        if (!$folha->emConferencia()) {
            throw new DomainException('Só é possível cancelar uma folha em conferência. Folha confirmada já gerou pagamentos.');
        }

        $folha->forceFill(['status' => FolhaConsignacao::CANCELADA])->save();
    }

    /** MENSALIDADE -> mensalidade; BENEFICIOS -> beneficios (tipo do pagamento) */
    public function tipoPagamento(?string $especie): string
    {
        $tipo = Str::of((string) $especie)->ascii()->lower()->trim()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString();

        return $tipo === '' ? 'mensalidade' : $tipo;
    }

    /** Soma das secretarias em que o governo reteve o valor inteiro (repasse em atraso) */
    public function repasseEmAtraso(FolhaConsignacao $folha): float
    {
        return round((float) $folha->secretarias()
            ->where('total', '>', 0)
            ->whereColumn('retencao', '>=', 'total')
            ->sum('retencao'), 2);
    }

    private function lancar(FolhaConsignacao $folha, string $tipo, float $valor, string $categoria, string $data, ?int $contaId, string $descricao, bool $pago = true, ?string $vencimento = null): void
    {
        $cat = FinanceiroCategoria::firstOrCreate(
            ['nome' => $categoria, 'tipo' => $tipo],
            ['descricao' => 'Criada automaticamente pela importação da folha de consignações']
        );

        FinanceiroLancamento::create([
            'tipo' => $tipo,
            'valor' => $valor,
            'data_lancamento' => $data,
            'data_vencimento' => $vencimento,
            'data_pagamento' => $pago ? $data : null,
            'situacao' => $pago ? 'pago' : 'pendente',
            'repeticao' => 'unica',
            'categoria_id' => $cat->id,
            'categoria_nome' => $cat->nome,
            'conta_id' => $contaId,
            'descricao' => $descricao,
            'origem' => FinanceiroLancamento::ORIGEM_FOLHA,
            'origem_id' => $folha->id,
        ]);
    }

    private function normalizarItens(array $linhas): Collection
    {
        return collect($linhas)->map(function ($l) {
            $cpf = preg_replace('/\D/', '', (string) ($l['cpf'] ?? ''));
            $valor = $this->decimal($l['valor'] ?? null);

            if ($cpf === '' || $valor === null) {
                return null; // linha de total, vazia ou sem valor
            }

            return [
                'nome' => mb_substr(trim((string) ($l['nome'] ?? '')), 0, 255) ?: '(sem nome)',
                'cpf' => $this->cpf($cpf), // o Excel tira o zero da frente
                'matricula' => $this->texto($l['matricula'] ?? null, 30),
                'vinculo' => $this->texto($l['vinculo'] ?? null, 10),
                'pensao' => $this->texto($l['pensao'] ?? null, 10),
                'situacao_folha' => $this->texto($l['situacao'] ?? null, 40),
                'secretaria' => $this->texto($l['secretaria'] ?? null, 255),
                'empresa' => $this->texto($l['empresa'] ?? null, 255),
                'especie' => $this->texto($l['especie'] ?? null, 60),
                'valor' => $valor,
                'numfolha' => $this->texto($l['numfolha'] ?? null, 10),
                'tipofolha' => $this->texto($l['tipofolha'] ?? null, 30),
                'contrato' => $this->texto($l['numerocontrato'] ?? ($l['contrato'] ?? null), 60),
                'competencia' => $this->competencia($l['mes_referencia'] ?? ($l['mesreferencia'] ?? null)),
            ];
        })->filter()->values();
    }

    private function lerResumo(UploadedFile $arquivo): Collection
    {
        $linhas = $this->leitor->ler($arquivo->getRealPath(), $arquivo->getClientOriginalName(), ['secretaria', 'total']);

        return collect($linhas)
            ->filter(fn ($l) => trim((string) ($l['secretaria'] ?? '')) !== '' && $this->decimal($l['total'] ?? null) !== null)
            ->map(function ($l) {
                $total = $this->decimal($l['total']);
                $retencao = $this->decimal($l['fundeb'] ?? ($l['retencao'] ?? null)) ?? 0.0;
                $liquido = $this->decimal($l['liquido'] ?? null);

                return [
                    'secretaria' => $this->texto($l['secretaria'], 255),
                    'empresa' => $this->texto($l['empresa'] ?? null, 255),
                    'numfolha' => $this->texto($l['numfolha'] ?? null, 10),
                    'total' => round($total, 2),
                    'retencao' => round($retencao, 2),
                    // Sem líquido na planilha = tudo retido
                    'liquido' => round($liquido ?? max($total - $retencao, 0), 2),
                ];
            })->values();
    }

    private function competencia($valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (is_numeric($valor) && $valor > 20000) {
            return Carbon::parse(LeitorPlanilha::dataExcel((float) $valor))->startOfMonth()->toDateString();
        }

        $valor = trim((string) $valor);

        if (preg_match('/^(\d{1,2})\/(\d{4})$/', $valor, $m)) {
            return Carbon::create((int) $m[2], (int) $m[1], 1)->toDateString();
        }

        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})/', $valor, $m)) {
            return Carbon::create((int) $m[3], (int) $m[2], 1)->toDateString();
        }

        try {
            return Carbon::parse($valor)->startOfMonth()->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function decimal($valor): ?float
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (is_int($valor) || is_float($valor)) {
            return round((float) $valor, 2);
        }

        $valor = preg_replace('/[^\d,.\-]/', '', (string) $valor);
        if ($valor === '' || $valor === '-') {
            return null;
        }

        // "1.234,56" -> 1234.56 ; "1234.56" fica como está
        if (str_contains($valor, ',')) {
            $valor = str_replace(['.', ','], ['', '.'], $valor);
        }

        return is_numeric($valor) ? round((float) $valor, 2) : null;
    }

    /** Só os números do CPF, com os zeros da frente (o Excel e cadastros antigos os perdem) */
    private function cpf(?string $cpf): string
    {
        return str_pad(preg_replace('/\D/', '', (string) $cpf), 11, '0', STR_PAD_LEFT);
    }

    private function texto($valor, int $max): ?string
    {
        if ($valor === null) {
            return null;
        }

        $valor = preg_replace('/\s+/', ' ', trim(is_float($valor) && floor($valor) == $valor ? (string) (int) $valor : (string) $valor));

        return $valor === '' ? null : mb_substr($valor, 0, $max);
    }
}
