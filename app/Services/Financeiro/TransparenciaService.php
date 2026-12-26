<?php

namespace App\Services\Financeiro;

use App\Models\Financeiro\DecisaoInstancia;
use App\Models\Financeiro\Publicacao;
use App\Models\PrestacaoContas;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Monta os períodos da Transparência.
 *
 * Decisão final de cada mês: vale a instância mais alta que decidiu sobre ele
 *   Assembleia Geral > Conselho Deliberativo > Conselho Fiscal.
 * (O Conselho Deliberativo decide quando o Conselho Fiscal não aprova ou falta; a Assembleia Geral é a instância máxima.)
 * O associado vê só os meses cuja decisão final é de aprovação e que foram liberados para divulgação
 * (pedido do Tesoureiro com o aval do Presidente).
 *
 * Mensal, trimestral, quadrimestral e semestral: só aparecem com todos os meses aprovados.
 * Anual: o ano em andamento aparece como parcial (até o último mês aprovado).
 * Mandato: vem do registro da decisão sobre as contas do mandato, com os meses aprovados dentro dele.
 */
class TransparenciaService
{
    public const MESES_POR_PERIODO = ['mensal' => 1, 'bimestral' => 2, 'trimestral' => 3, 'quadrimestral' => 4, 'semestral' => 6, 'anual' => 12];

    private const NOMES = ['bimestral' => 'bimestre', 'trimestral' => 'trimestre', 'quadrimestral' => 'quadrimestre', 'semestral' => 'semestre'];

    private const MESES = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    private ?Collection $decisoes = null;

    public function decisoes(): Collection
    {
        return $this->decisoes ??= DecisaoInstancia::orderByDesc('data_decisao')->orderByDesc('id')->get();
    }

    /**
     * Decisão final de um mês já remetido ao Conselho Fiscal.
     * @return array{instancia: string, nome: string, resultado: string, aprovado: bool, decisao: ?DecisaoInstancia}
     */
    public function decisaoFinal(PrestacaoContas $p): array
    {
        $acima = $this->decisoes()->filter(fn (DecisaoInstancia $d) => $d->cobre($p->competencia))
            ->sortByDesc(fn ($d) => $d->forca() * 1e10 + $d->data_decisao->timestamp)->first();
        if ($acima) {
            return ['instancia' => $acima->instancia, 'nome' => $acima->instanciaNome(), 'resultado' => $acima->resultado, 'aprovado' => $acima->aprovou(), 'decisao' => $acima];
        }
        $aprovado = in_array($p->status, [PrestacaoContas::APROVADA, PrestacaoContas::APROVADA_RESSALVAS], true);

        return ['instancia' => 'conselho_fiscal', 'nome' => 'Conselho Fiscal', 'resultado' => $p->status, 'aprovado' => $aprovado, 'decisao' => null];
    }

    /**
     * Meses aprovados (decisão final), cada um com ->decisao_final.
     * $soDivulgados: só os liberados para divulgação (o que o associado vê); false para a tesouraria escolher o que divulgar.
     */
    public function aprovadas(bool $soDivulgados = true): Collection
    {
        $publicadas = $soDivulgados ? Publicacao::where('status', Publicacao::PUBLICADA)->get() : collect();

        return PrestacaoContas::whereIn('status', PrestacaoContas::VISIVEIS_AO_CONSELHO)->orderBy('competencia')->get()
            ->each(fn ($p) => $p->setAttribute('decisao_final', $this->decisaoFinal($p)))
            ->filter(fn ($p) => $p->decisao_final['aprovado'])
            ->filter(fn ($p) => !$soDivulgados || $publicadas->contains(fn (Publicacao $pub) => $pub->cobre($p->competencia)))
            ->values();
    }

    /** Períodos aprovados que a tesouraria ainda pode pedir para divulgar (nem divulgados nem aguardando aval) */
    public function paraDivulgar(string $periodicidade): Collection
    {
        $abertas = Publicacao::whereIn('status', [Publicacao::AGUARDANDO, Publicacao::PUBLICADA])->get();

        return $this->periodos($periodicidade, $this->aprovadas(false))
            ->reject(fn ($p) => $p['meses']->every(fn ($m) => $abertas->contains(fn (Publicacao $pub) => $pub->cobre($m->competencia))))
            ->values();
    }

    /**
     * Períodos disponíveis numa periodicidade, do mais recente ao mais antigo.
     * @return Collection<int, array{chave: string, nome: string, inicio: Carbon, fim: Carbon, meses: Collection, parcial: bool, decisoes: Collection}>
     */
    public function periodos(string $periodicidade, ?Collection $aprovadas = null): Collection
    {
        $aprovadas ??= $this->aprovadas();

        if ($periodicidade === 'mandato') {
            return $this->decisoes()->where('tipo', 'mandato')->sortByDesc(fn ($d) => $d->forca() * 1e10 + $d->data_decisao->timestamp)
                ->unique(fn ($d) => $d->inicio->format('Y-m') . $d->fim->format('Y-m'))->sortByDesc('fim')->values()
                ->filter(fn (DecisaoInstancia $d) => $d->aprovou())
                ->map(function (DecisaoInstancia $d) use ($aprovadas) {
                    $meses = $aprovadas->filter(fn ($p) => $d->cobre($p->competencia))->values();

                    return ['chave' => 'm' . $d->id, 'nome' => $d->descricao, 'inicio' => $d->inicio, 'fim' => $d->fim, 'meses' => $meses,
                        'parcial' => $meses->count() < $d->inicio->diffInMonths($d->fim) + 1, 'decisoes' => collect([$d])];
                })->filter(fn ($p) => $p['meses']->isNotEmpty())->values();
        }

        $n = self::MESES_POR_PERIODO[$periodicidade] ?? 12;
        $ultimoAno = (int) ($aprovadas->last()?->competencia->format('Y') ?? 0);

        return $aprovadas->groupBy(fn ($p) => $p->competencia->format('Y') . '-' . intdiv((int) $p->competencia->format('n') - 1, $n))
            ->map(function (Collection $meses, string $chave) use ($n, $periodicidade, $ultimoAno) {
                [$ano, $indice] = array_map('intval', explode('-', $chave));
                $inicio = Carbon::create($ano, $indice * $n + 1, 1)->startOfDay();
                $fim = $inicio->copy()->addMonths($n - 1);
                $parcial = $meses->count() < $n;
                if ($parcial && !($periodicidade === 'anual' && $ano === $ultimoAno)) {
                    return null; // período sem todos os meses aprovados não aparece
                }
                $nome = match ($periodicidade) {
                    'mensal' => ucfirst(self::MESES[$inicio->month]) . ' de ' . $ano,
                    'anual' => (string) $ano . ($parcial ? ' (parcial, até ' . self::MESES[(int) $meses->last()->competencia->format('n')] . ')' : ''),
                    default => ($indice + 1) . 'º ' . self::NOMES[$periodicidade] . ' de ' . $ano,
                };
                // Decisões tomadas exatamente sobre este período (ex.: Assembleia que aprovou as contas do ano)
                $decisoes = $this->decisoes()->filter(fn ($d) => $d->inicio->isSameMonth($inicio) && $d->fim->isSameMonth($fim))->values();

                return ['chave' => $chave, 'nome' => $nome, 'inicio' => $inicio, 'fim' => $fim, 'meses' => $meses->values(), 'parcial' => $parcial, 'decisoes' => $decisoes];
            })->filter()->sortByDesc(fn ($p) => $p['inicio']->timestamp)->values();
    }

    /** Totais e percentuais de um conjunto de meses aprovados */
    public function resumo(Collection $meses): array
    {
        $despesas = [];
        $receitas = [];
        foreach ($meses as $p) {
            foreach ($p->resumo['despesas_por_categoria'] ?? [] as $categoria => $d) {
                $despesas[$categoria] = ($despesas[$categoria] ?? 0) + (float) $d['valor'];
            }
            foreach ($p->resumo['receitas_por_categoria'] ?? [] as $categoria => $d) {
                $receitas[$categoria] = ($receitas[$categoria] ?? 0) + (float) $d['valor'];
            }
        }
        arsort($despesas);
        arsort($receitas);
        $td = array_sum($despesas);
        $tr = array_sum($receitas);

        // Grupos de despesa (nomeados pela tesouraria): a categoria diz o grupo; sem grupo, "Outras despesas"
        $cats = \App\Models\FinanceiroCategoria::with('grupo')->where('tipo', 'despesa')->get()->keyBy(fn ($c) => mb_strtolower($c->nome));
        $grupos = [];
        foreach ($despesas as $categoria => $valor) {
            $g = $cats->get(mb_strtolower($categoria))?->grupo;
            $nome = $g?->nome ?? 'Outras despesas';
            $grupos[$nome] ??= ['valor' => 0, 'beneficio' => (bool) $g?->beneficio_associado, 'ordem' => $g?->ordem ?? 999, 'categorias' => []];
            $grupos[$nome]['valor'] += $valor;
            $grupos[$nome]['categorias'][$categoria] = ['valor' => $valor, 'pct' => $td > 0 ? round($valor / $td * 100, 1) : 0];
        }
        $grupos = collect($grupos)->map(fn ($g) => $g + ['pct' => $td > 0 ? round($g['valor'] / $td * 100, 1) : 0])
            ->sortBy([['beneficio', 'desc'], ['valor', 'desc']]);

        return [
            'grupos' => $grupos,
            'pctBeneficio' => round($grupos->where('beneficio', true)->sum('pct'), 1),
            'valorBeneficio' => $grupos->where('beneficio', true)->sum('valor'),
            'despesas' => collect($despesas)->map(fn ($v) => ['valor' => $v, 'pct' => $td > 0 ? round($v / $td * 100, 1) : 0]),
            'receitas' => collect($receitas)->map(fn ($v) => ['valor' => $v, 'pct' => $tr > 0 ? round($v / $tr * 100, 1) : 0]),
            'totalDespesas' => $td,
            'totalReceitas' => $tr,
            'saldoFinal' => $meses->last()?->saldo_final,
        ];
    }
}
