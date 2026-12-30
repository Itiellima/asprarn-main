<?php

namespace App\Services\Financeiro;

use App\Models\Cobranca;
use App\Models\FinanceiroCategoria;
use App\Models\FinanceiroContaBancaria;
use App\Models\FinanceiroLancamento;
use App\Models\User;
use App\Services\AuditoriaService;
use App\Services\Cobranca\CobrancaService;
use App\Support\LeitorPlanilha;
use App\Support\Ofx;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Importa o extrato do banco (OFX) e planilhas de lançamentos (Excel/CSV).
 * Primeiro mostra o que encontrou (com sugestões: esta entrada paga a cobrança X), depois grava o que a pessoa confirmar.
 * Cada transação do OFX entra uma vez só (pelo identificador do banco).
 */
class ImportacaoExtratoService
{
    public function __construct(private CobrancaService $cobrancas, private LancamentoService $lancamentos, private AuditoriaService $auditoria)
    {
    }

    /** @return array<int, array> transações com 'ja_importada' e 'sugestao' (cobrança) */
    public function lerOfx(string $conteudo, FinanceiroContaBancaria $conta): array
    {
        $ofx = app(Ofx::class)->ler($conteudo);
        $jaTem = DB::table('financeiro_extrato_importado')->where('conta_id', $conta->id)->pluck('fitid')->flip();
        $abertas = Cobranca::with('associado')->where('status', 'pendente')->get();

        return collect($ofx['transacoes'])->map(function ($t) use ($jaTem, $abertas) {
            $t['ja_importada'] = $jaTem->has($t['fitid']);
            $t['sugestao'] = $t['tipo'] === 'credito' ? $this->sugerirCobranca($t, $abertas) : null;

            return $t;
        })->all();
    }

    /** Entrada com o número da cobrança no Pix (ASPRA000012/2026 → ASPRA0000122026) ou com o nome do associado e o mesmo valor */
    private function sugerirCobranca(array $t, $abertas): ?array
    {
        $texto = Str::upper(Str::ascii($t['descricao']));
        $mesmoValor = $abertas->filter(fn ($c) => abs((float) $c->valor - $t['valor']) < 0.01);
        foreach ($abertas as $c) {
            if (str_contains(preg_replace('/[^A-Z0-9]/', '', $texto), 'ASPRA' . str_replace('/', '', $c->numero))) {
                return ['id' => $c->id, 'numero' => $c->numero, 'nome' => $c->associado?->nome, 'motivo' => 'número da cobrança no Pix'];
            }
        }
        foreach ($mesmoValor as $c) {
            $partes = array_filter(explode(' ', Str::upper(Str::ascii((string) $c->associado?->nome))), fn ($p) => strlen($p) > 2);
            $acertos = count(array_filter($partes, fn ($p) => str_contains($texto, $p)));
            if ($partes && $acertos >= min(2, count($partes))) {
                return ['id' => $c->id, 'numero' => $c->numero, 'nome' => $c->associado?->nome, 'motivo' => 'nome do associado e mesmo valor'];
            }
        }

        return null;
    }

    /**
     * Grava as escolhas: para cada transação, 'cobranca' (dá baixa), 'lancamento' (receita/despesa paga com categoria) ou 'ignorar'.
     * @param array<int, array> $transacoes as lidas do arquivo (guardadas entre a prévia e a gravação)
     * @param array<string, array{acao: string, cobranca_id?: int, categoria_id?: int}> $escolhas por fitid
     */
    public function gravarOfx(User $u, FinanceiroContaBancaria $conta, array $transacoes, array $escolhas): array
    {
        $feito = ['cobrancas' => 0, 'lancamentos' => 0, 'ignoradas' => 0, 'repetidas' => 0];
        foreach ($transacoes as $t) {
            $e = $escolhas[$t['fitid']] ?? ['acao' => 'ignorar'];
            if (DB::table('financeiro_extrato_importado')->where('conta_id', $conta->id)->where('fitid', $t['fitid'])->exists()) {
                $feito['repetidas']++;
                continue;
            }
            DB::transaction(function () use ($u, $conta, $t, $e, &$feito) {
                $destino = 'ignorada';
                $destinoId = null;
                if ($e['acao'] === 'cobranca' && !empty($e['cobranca_id']) && $t['tipo'] === 'credito') {
                    $c = Cobranca::findOrFail($e['cobranca_id']);
                    $this->cobrancas->baixar($c, ['pago_em' => $t['data'], 'valor_pago' => $t['valor'], 'forma' => str_contains(Str::upper($t['descricao']), 'PIX') ? 'pix' : 'transferencia'], $u, 'extrato');
                    $destino = 'cobranca';
                    $destinoId = $c->id;
                    $feito['cobrancas']++;
                } elseif ($e['acao'] === 'lancamento') {
                    $this->lancamentos->exigirMesAberto($t['data']);
                    $cat = !empty($e['categoria_id']) ? FinanceiroCategoria::find($e['categoria_id']) : null;
                    $l = FinanceiroLancamento::create([
                        'tipo' => $t['tipo'] === 'credito' ? 'receita' : 'despesa', 'valor' => abs($t['valor']),
                        'data_lancamento' => $t['data'], 'data_pagamento' => $t['data'], 'situacao' => 'pago', 'repeticao' => 'unica',
                        'categoria_id' => $cat?->id, 'categoria_nome' => $cat?->nome, 'conta_id' => $conta->id,
                        'descricao' => mb_substr($t['descricao'] ?: 'Movimento do extrato', 0, 250), 'observacao' => 'Importado do extrato (OFX)',
                        'origem' => FinanceiroLancamento::ORIGEM_OFX,
                    ]);
                    $destino = 'lancamento';
                    $destinoId = $l->id;
                    $feito['lancamentos']++;
                } else {
                    $feito['ignoradas']++;
                }
                DB::table('financeiro_extrato_importado')->insert(['conta_id' => $conta->id, 'fitid' => $t['fitid'], 'data' => $t['data'], 'valor' => $t['valor'],
                    'descricao' => $t['descricao'], 'destino' => $destino, 'destino_id' => $destinoId, 'importado_por' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
            });
        }
        $this->auditoria->registrar('criado', ['recurso_tipo' => 'ExtratoOfx', 'recurso_id' => $conta->id,
            'recurso_descricao' => "Extrato OFX importado na conta {$conta->nome}: {$feito['cobrancas']} baixa(s) de cobrança, {$feito['lancamentos']} lançamento(s), {$feito['ignoradas']} ignorada(s)"]);

        return $feito;
    }

    /** Acima disso o PHP poderia cortar as marcações da prévia sem avisar (max_input_vars) */
    public const MAX_LINHAS = 800;

    /**
     * Planilha de lançamentos (Excel ou CSV). Colunas: data, descrição, valor; opcionais: tipo (receita/despesa — sem ela,
     * valor negativo é despesa), categoria, conta, situação (pago/pendente), vencimento.
     *
     * @return array{linhas: array<int, array>, ignoradas: array<int, array{linha: int, motivo: string, texto: string}>}
     *         cada linha traz 'avisos' (o que conferir) e 'repetido' (já está no sistema: vem desmarcada na prévia)
     */
    public function lerPlanilha(string $caminho, string $nome): array
    {
        $registros = app(LeitorPlanilha::class)->ler($caminho, $nome, ['data', 'descricao', 'valor'], true);
        $contas = $this->porNome(FinanceiroContaBancaria::orderBy('id')->get());
        $categorias = FinanceiroCategoria::orderBy('id')->get()->groupBy('tipo')->map(fn ($g) => $this->porNome($g));
        $linhas = $ignoradas = [];

        foreach ($registros as $l) {
            $valor = $this->numero($l['valor'] ?? null);
            $data = $this->data($l['data'] ?? null);
            $situacao = $this->situacao($l['situacao'] ?? null);
            $motivo = match (true) {
                !$data => 'data vazia ou inválida',
                $valor === null => 'valor vazio ou inválido',
                abs($valor) < 0.005 => 'valor zero',
                $situacao === 'cancelado' => 'lançamento cancelado',
                default => null,
            };
            if ($motivo) {
                $ignoradas[] = ['linha' => $l['_linha'], 'motivo' => $motivo,
                    'texto' => mb_substr(collect([$l['data'] ?? null, $l['descricao'] ?? null, $l['valor'] ?? null])->filter(fn ($v) => trim((string) $v) !== '')->implode(' · '), 0, 160)];
                continue;
            }

            $avisos = [];
            $tipo = $this->simples($l['tipo'] ?? '');
            $tipo = Str::startsWith($tipo, ['rec', 'ent']) ? 'receita' : (Str::startsWith($tipo, ['des', 'sai', 'gast']) ? 'despesa' : ($valor < 0 ? 'despesa' : 'receita'));
            if ($situacao === null) {
                $avisos[] = 'situação "' . mb_substr(trim((string) $l['situacao']), 0, 30) . '" não reconhecida: entra como pago';
                $situacao = 'pago';
            }

            $conta = trim((string) ($l['conta'] ?? ''));
            $achada = $contas[$this->simples($conta)] ?? null;
            if ($conta !== '' && !$achada) {
                $avisos[] = "conta \"{$conta}\" não encontrada";
            }
            $categoria = trim((string) ($l['categoria'] ?? ''));
            $catAchada = $categorias[$tipo][$this->simples($categoria)] ?? null;
            if ($categoria !== '' && !$catAchada) {
                $avisos[] = 'categoria nova: será criada';
            }

            $linhas[] = ['linha' => $l['_linha'], 'data' => $data, 'descricao' => mb_substr(trim((string) ($l['descricao'] ?? '')), 0, 250) ?: 'Lançamento importado',
                'valor' => round(abs($valor), 2), 'tipo' => $tipo, 'categoria' => $catAchada?->nome ?? $categoria, 'conta' => $achada?->nome ?? '', 'conta_id' => $achada?->id,
                'situacao' => $situacao, 'vencimento' => $this->data($l['vencimento'] ?? null), 'avisos' => $avisos, 'repetido' => false];
        }
        if (!$linhas) {
            throw new DomainException('Nenhuma linha com data e valor válidos.');
        }
        if (count($linhas) > self::MAX_LINHAS) {
            throw new DomainException('A planilha tem ' . count($linhas) . ' lançamentos. Divida em arquivos de até ' . self::MAX_LINHAS . ' (por exemplo, um por mês).');
        }

        return ['linhas' => $this->marcarRepetidos($linhas), 'ignoradas' => $ignoradas];
    }

    /**
     * Compara com o que já está no sistema (menos os cancelados): mesmo tipo, valor, data e descrição = repetido;
     * só a descrição diferente (ex.: veio do extrato do banco) = parecido, fica marcado com aviso.
     * Cada lançamento do sistema "gasta" uma linha: duas tarifas iguais no mesmo dia não viram repetidas à toa.
     */
    private function marcarRepetidos(array $linhas): array
    {
        $datas = array_values(array_unique(array_column($linhas, 'data')));
        $chave = fn ($tipo, $valor, $data) => $tipo . '|' . number_format((float) $valor, 2, '.', '') . '|' . $data;
        $existentes = [];
        FinanceiroLancamento::where('situacao', '!=', 'cancelado')
            ->where(fn ($q) => $q->whereBetween('data_lancamento', [min($datas), max($datas) . ' 23:59:59'])->orWhereBetween('data_pagamento', [min($datas), max($datas) . ' 23:59:59']))
            ->get(['id', 'tipo', 'valor', 'data_lancamento', 'data_pagamento', 'descricao'])
            ->each(function ($e) use (&$existentes, $chave) {
                foreach (array_unique(array_filter([$e->data_lancamento?->toDateString(), $e->data_pagamento?->toDateString()])) as $data) {
                    $existentes[$chave($e->tipo, $e->valor, $data)][$e->id] = $this->simples($e->descricao);
                }
            });

        $usados = [];
        foreach ([true, false] as $exato) { // primeiro os iguais, depois os parecidos com o que sobrou
            foreach ($linhas as $i => $l) {
                if ($l['repetido']) {
                    continue;
                }
                foreach ($existentes[$chave($l['tipo'], $l['valor'], $l['data'])] ?? [] as $id => $descricao) {
                    if (isset($usados[$id]) || ($exato && $descricao !== $this->simples($l['descricao']))) {
                        continue;
                    }
                    $usados[$id] = true;
                    $linhas[$i]['repetido'] = $exato;
                    $linhas[$i]['avisos'][] = $exato ? "já está no sistema (nº {$id})" : "parecido com o lançamento nº {$id} (mesma data e valor)";
                    break;
                }
            }
        }

        $vistas = [];
        foreach ($linhas as $i => $l) {
            $k = $chave($l['tipo'], $l['valor'], $l['data']) . '|' . $this->simples($l['descricao']);
            if (isset($vistas[$k])) {
                $linhas[$i]['avisos'][] = "igual à linha {$vistas[$k]} da planilha";
            }
            $vistas[$k] ??= $l['linha'];
        }

        return $linhas;
    }

    /** @param int|null $contaPadrao conta para as linhas que vieram sem conta ou com uma que não existe */
    public function gravarPlanilha(User $u, array $linhas, array $marcadas, ?int $contaPadrao = null): int
    {
        $n = 0;
        DB::transaction(function () use ($linhas, $marcadas, $contaPadrao, &$n) {
            foreach ($linhas as $i => $l) {
                if (!in_array((string) $i, $marcadas, true)) {
                    continue;
                }
                if ($l['situacao'] === 'pago') {
                    $this->lancamentos->exigirMesAberto($l['data']);
                }
                $cat = $l['categoria'] !== '' ? FinanceiroCategoria::firstOrCreate(['nome' => $l['categoria'], 'tipo' => $l['tipo']], ['descricao' => 'Criada na importação de planilha']) : null;
                FinanceiroLancamento::create([
                    'tipo' => $l['tipo'], 'valor' => $l['valor'], 'data_lancamento' => $l['data'], 'data_vencimento' => $l['vencimento'],
                    'data_pagamento' => $l['situacao'] === 'pago' ? $l['data'] : null, 'situacao' => $l['situacao'], 'repeticao' => 'unica',
                    'categoria_id' => $cat?->id, 'categoria_nome' => $cat?->nome, 'conta_id' => $l['conta_id'] ?? $contaPadrao, 'descricao' => $l['descricao'],
                    'observacao' => 'Importado de planilha', 'origem' => FinanceiroLancamento::ORIGEM_PLANILHA,
                ]);
                $n++;
            }
        });
        $this->auditoria->registrar('criado', ['recurso_tipo' => 'PlanilhaLancamentos', 'recurso_id' => null, 'recurso_descricao' => "Planilha de lançamentos importada: {$n} lançamento(s)"], $u);

        return $n;
    }

    /** Texto para comparar: sem acento, maiúscula nem espaço sobrando */
    private function simples($texto): string
    {
        return Str::of((string) $texto)->ascii()->lower()->squish()->value();
    }

    /** Itens pelo nome simplificado; com nomes iguais, fica o mais antigo */
    private function porNome(\Illuminate\Support\Collection $itens): array
    {
        return $itens->reverse()->keyBy(fn ($i) => $this->simples($i->nome))->all();
    }

    /** 'pago', 'pendente', 'cancelado' ou null se não reconhecer. Vazio é pago. */
    private function situacao($v): ?string
    {
        $s = $this->simples($v);

        return match (true) {
            $s === '', Str::startsWith($s, ['pag', 'receb', 'quit', 'liquid', 'baixad']) => 'pago',
            Str::startsWith($s, ['pend', 'abert', 'em abert', 'a pagar', 'a receber', 'a vencer', 'nao pag', 'nao receb', 'atras', 'em atras', 'vencid']) => 'pendente',
            Str::startsWith($s, ['cancel']) => 'cancelado',
            default => null,
        };
    }

    private function numero($v): ?float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $s = trim(str_replace(['R$', ' '], '', (string) $v));
        if ($s === '') {
            return null;
        }
        if (str_contains($s, ',') || preg_match('/^-?\d{1,3}(\.\d{3})+$/', $s)) { // "1.234,56" ou "1.234" (milhar)
            $s = str_replace(['.', ','], ['', '.'], $s);
        }

        return is_numeric($s) ? (float) $s : null;
    }

    private function data($v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v) && (float) $v > 20000) {
            return LeitorPlanilha::dataExcel((float) $v);
        }
        foreach (['d/m/Y', 'j/n/Y', 'Y-m-d', 'd-m-Y', 'd/m/y'] as $f) {
            try {
                $d = Carbon::createFromFormat($f, trim((string) $v));
                if ($d && $d->format($f) === trim((string) $v)) {
                    return $d->toDateString();
                }
            } catch (\Throwable) {
            }
        }

        return null;
    }
}
