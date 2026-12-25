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

    /**
     * Planilha de lançamentos (Excel ou CSV). Colunas: data, descrição, valor; opcionais: tipo (receita/despesa — sem ela,
     * valor negativo é despesa), categoria, conta, situação (pago/pendente), vencimento.
     */
    public function lerPlanilha(string $caminho, string $nome): array
    {
        $linhas = app(LeitorPlanilha::class)->ler($caminho, $nome, ['data', 'descricao', 'valor']);
        $saida = [];
        foreach ($linhas as $i => $l) {
            $valor = $this->numero($l['valor'] ?? null);
            $data = $this->data($l['data'] ?? null);
            if ($valor === null || !$data) {
                continue;
            }
            $tipo = Str::of((string) ($l['tipo'] ?? ''))->ascii()->lower()->value();
            $tipo = str_starts_with($tipo, 'rec') || str_starts_with($tipo, 'ent') ? 'receita' : (str_starts_with($tipo, 'des') || str_starts_with($tipo, 'sai') ? 'despesa' : ($valor < 0 ? 'despesa' : 'receita'));
            $sit = Str::of((string) ($l['situacao'] ?? 'pago'))->ascii()->lower()->value();
            $saida[] = ['linha' => $i + 2, 'data' => $data, 'descricao' => mb_substr(trim((string) ($l['descricao'] ?? '')), 0, 250) ?: 'Lançamento importado',
                'valor' => abs($valor), 'tipo' => $tipo, 'categoria' => trim((string) ($l['categoria'] ?? '')), 'conta' => trim((string) ($l['conta'] ?? '')),
                'situacao' => str_starts_with($sit, 'pend') || str_starts_with($sit, 'abert') ? 'pendente' : 'pago', 'vencimento' => $this->data($l['vencimento'] ?? null)];
        }
        if (!$saida) {
            throw new DomainException('Nenhuma linha com data e valor válidos.');
        }

        return $saida;
    }

    public function gravarPlanilha(User $u, array $linhas, array $marcadas): int
    {
        $n = 0;
        DB::transaction(function () use ($linhas, $marcadas, &$n) {
            foreach ($linhas as $i => $l) {
                if (!in_array((string) $i, $marcadas, true)) {
                    continue;
                }
                if ($l['situacao'] === 'pago') {
                    $this->lancamentos->exigirMesAberto($l['data']);
                }
                $cat = $l['categoria'] !== '' ? FinanceiroCategoria::firstOrCreate(['nome' => $l['categoria'], 'tipo' => $l['tipo']], ['descricao' => 'Criada na importação de planilha']) : null;
                $conta = $l['conta'] !== '' ? FinanceiroContaBancaria::where('nome', $l['conta'])->first() : null;
                FinanceiroLancamento::create([
                    'tipo' => $l['tipo'], 'valor' => $l['valor'], 'data_lancamento' => $l['data'], 'data_vencimento' => $l['vencimento'],
                    'data_pagamento' => $l['situacao'] === 'pago' ? $l['data'] : null, 'situacao' => $l['situacao'], 'repeticao' => 'unica',
                    'categoria_id' => $cat?->id, 'categoria_nome' => $cat?->nome, 'conta_id' => $conta?->id, 'descricao' => $l['descricao'],
                    'observacao' => 'Importado de planilha', 'origem' => FinanceiroLancamento::ORIGEM_PLANILHA,
                ]);
                $n++;
            }
        });
        $this->auditoria->registrar('criado', ['recurso_tipo' => 'PlanilhaLancamentos', 'recurso_id' => null, 'recurso_descricao' => "Planilha de lançamentos importada: {$n} lançamento(s)"], $u);

        return $n;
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
        if (str_contains($s, ',')) {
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
        foreach (['d/m/Y', 'Y-m-d', 'd-m-Y', 'd/m/y'] as $f) {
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
