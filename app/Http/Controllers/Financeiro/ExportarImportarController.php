<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\ContadorConfig;
use App\Models\FinanceiroCategoria;
use App\Models\FinanceiroContaBancaria;
use App\Services\AuditoriaService;
use App\Services\Financeiro\ExportacaoFinanceiraService;
use App\Services\Financeiro\ImportacaoExtratoService;
use App\Services\Financeiro\RelatorioFinanceiroService;
use Illuminate\Support\Carbon;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Financeiro → Exportar / importar (para o contador) e Importar extrato (OFX).
 * As rotas do contador usam as mesmas exportações, com os nomes dos associados só se a ASPRA permitir.
 */
class ExportarImportarController extends Controller
{
    public function __construct(private ExportacaoFinanceiraService $exportacao, private ImportacaoExtratoService $importacao)
    {
    }

    private function contador(Request $request): bool
    {
        return $request->user()->hasRole('contador') && !$request->user()->hasAnyRole(['presidente', 'presidente_deliberativo', 'admin', 'financeiro']);
    }

    private function periodo(Request $request): array
    {
        $d = $request->validate(['de' => ['nullable', 'date'], 'ate' => ['nullable', 'date', 'after_or_equal:de'], 'conta_id' => ['nullable', 'exists:financeiro_contas_bancarias,id'],
            'nomes' => ['nullable', 'boolean']]);
        $de = Carbon::parse($d['de'] ?? now()->subMonthNoOverflow()->startOfMonth())->startOfDay();
        $ate = Carbon::parse($d['ate'] ?? $de->copy()->endOfMonth())->startOfDay();
        abort_if($de->diffInDays($ate) > 400, 422, 'Escolha um período de até 13 meses.');
        // O contador segue o que a ASPRA marcou; a equipe do financeiro escolhe na hora
        $nomes = $this->contador($request) ? ContadorConfig::atual()->mostrar_nomes : (bool) ($d['nomes'] ?? ContadorConfig::atual()->mostrar_nomes);

        return [$de, $ate, isset($d['conta_id']) ? (int) $d['conta_id'] : null, $nomes];
    }

    public function index()
    {
        return view('financeiro.exportar.index', ['contas' => FinanceiroContaBancaria::orderBy('nome')->get(), 'config' => ContadorConfig::atual(),
            'previa' => session('previa_planilha') ? Cache::get(session('previa_planilha')) : null]);
    }

    public function exportar(Request $request, string $formato, AuditoriaService $auditoria)
    {
        abort_unless(in_array($formato, ['xlsx', 'csv', 'ofx', 'pdf', 'pacote'], true), 404);
        [$de, $ate, $conta, $nomes] = $this->periodo($request);
        $nome = 'ASPRA_financeiro_' . $de->format('Y-m-d') . '_a_' . $ate->format('Y-m-d');
        $auditoria->registrar('exportou', ['recurso_tipo' => 'Financeiro', 'recurso_id' => null,
            'recurso_descricao' => "Exportou o financeiro ({$formato}) de {$de->format('d/m/Y')} a {$ate->format('d/m/Y')}" . ($nomes ? ' com nomes' : ' sem nomes')]);

        return match ($formato) {
            'xlsx' => response($this->exportacao->xlsx($de, $ate, $conta, $nomes), 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"{$nome}.xlsx\""]),
            'csv' => response($this->exportacao->csv($de, $ate, $conta, $nomes), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$nome}.csv\""]),
            'ofx' => response($this->exportacao->ofx($de, $ate, $conta, $nomes), 200, ['Content-Type' => 'application/x-ofx', 'Content-Disposition' => "attachment; filename=\"{$nome}.ofx\""]),
            'pdf' => response($this->relatorioHtml($de, $ate, $conta, $nomes, true)),
            'pacote' => response($this->exportacao->pacote($de, $ate, $nomes, $this->relatorioHtml($de, $ate, null, $nomes, false)), 200,
                ['Content-Type' => 'application/zip', 'Content-Disposition' => "attachment; filename=\"ASPRA_pacote_contador_{$de->format('Y-m')}.zip\""]),
        };
    }

    /** Relatório do período para imprimir ou "Salvar como PDF" */
    private function relatorioHtml(Carbon $de, Carbon $ate, ?int $conta, bool $nomes, bool $imprimir): string
    {
        return view('financeiro.exportar.relatorio', [
            'de' => $de, 'ate' => $ate, 'resumo' => app(RelatorioFinanceiroService::class)->resumo($de, $ate),
            'lancamentos' => $this->exportacao->lancamentos($de, $ate, $conta, $nomes, true), 'conta' => $conta ? FinanceiroContaBancaria::find($conta) : null,
            'imprimir' => $imprimir,
        ])->render();
    }

    // ---------- Importar planilha de lançamentos (Excel/CSV) ----------

    /** Modelo em Excel, com as categorias e contas do sistema para escolher */
    public function modeloPlanilha(\App\Services\Financeiro\ModeloPlanilhaLancamentos $modelo)
    {
        return response($modelo->gerar(), 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="ASPRA_modelo_importar_lancamentos.xlsx"']);
    }

    public function lerPlanilha(Request $request)
    {
        $request->validate(['arquivo' => ['required', 'file', 'max:10240']]);
        try {
            $previa = $this->importacao->lerPlanilha($request->file('arquivo')->getRealPath(), $request->file('arquivo')->getClientOriginalName());
        } catch (DomainException|RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        $chave = 'previa_planilha_' . $request->user()->id . '_' . uniqid();
        Cache::put($chave, $previa, now()->addHour());

        return redirect()->route('financeiro.exportar.index')->with('previa_planilha', $chave)->withFragment('importar');
    }

    public function gravarPlanilha(Request $request)
    {
        $d = $request->validate(['chave' => ['required', 'string', 'starts_with:previa_planilha_' . $request->user()->id . '_'], 'linhas' => ['array'], 'linhas.*' => ['string'],
            'conta_padrao' => ['nullable', 'integer', 'exists:financeiro_contas_bancarias,id']]);
        $previa = Cache::pull($d['chave']);
        if (!isset($previa['linhas'])) {
            return redirect()->route('financeiro.exportar.index')->with('error', 'A prévia expirou. Envie a planilha de novo.');
        }
        try {
            $n = $this->importacao->gravarPlanilha($request->user(), $previa['linhas'], $d['linhas'] ?? [], isset($d['conta_padrao']) ? (int) $d['conta_padrao'] : null);
        } catch (DomainException $e) {
            return redirect()->route('financeiro.exportar.index')->with('error', $e->getMessage());
        }

        return redirect()->route('lancamentos.index')->with('success', "{$n} lançamento(s) importado(s) da planilha.");
    }

    // ---------- Extrato do banco (OFX) ----------

    public function ofx(Request $request)
    {
        $chave = session('previa_ofx');

        return view('financeiro.exportar.ofx', [
            'contas' => FinanceiroContaBancaria::orderBy('nome')->get(),
            'categorias' => FinanceiroCategoria::orderBy('tipo')->orderBy('nome')->get(),
            'previa' => $chave ? Cache::get($chave) : null, 'chave' => $chave,
            'historico' => \Illuminate\Support\Facades\DB::table('financeiro_extrato_importado')->selectRaw('conta_id, max(data) as ate, count(*) as n')->groupBy('conta_id')->get()->keyBy('conta_id'),
        ]);
    }

    public function lerOfx(Request $request)
    {
        $d = $request->validate(['arquivo' => ['required', 'file', 'max:10240'], 'conta_id' => ['required', 'exists:financeiro_contas_bancarias,id']]);
        $conta = FinanceiroContaBancaria::findOrFail($d['conta_id']);
        try {
            $transacoes = $this->importacao->lerOfx((string) file_get_contents($request->file('arquivo')->getRealPath()), $conta);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
        $chave = 'previa_ofx_' . $request->user()->id . '_' . uniqid();
        Cache::put($chave, ['conta_id' => $conta->id, 'transacoes' => $transacoes], now()->addHour());

        return redirect()->route('financeiro.ofx.index')->with('previa_ofx', $chave);
    }

    public function gravarOfx(Request $request)
    {
        $d = $request->validate(['chave' => ['required', 'string', 'starts_with:previa_ofx_' . $request->user()->id . '_'], 'acao' => ['array'],
            'acao.*' => [Rule::in(['cobranca', 'lancamento', 'ignorar'])], 'cobranca' => ['array'], 'categoria' => ['array']]);
        $previa = Cache::pull($d['chave']);
        if (!$previa) {
            return redirect()->route('financeiro.ofx.index')->with('error', 'A prévia expirou. Envie o arquivo de novo.');
        }
        $escolhas = [];
        foreach ($d['acao'] ?? [] as $fitid => $acao) {
            $escolhas[$fitid] = ['acao' => $acao, 'cobranca_id' => $request->input("cobranca.{$fitid}"), 'categoria_id' => $request->input("categoria.{$fitid}")];
        }
        try {
            $r = $this->importacao->gravarOfx($request->user(), FinanceiroContaBancaria::findOrFail($previa['conta_id']), $previa['transacoes'], $escolhas);
        } catch (DomainException $e) {
            return redirect()->route('financeiro.ofx.index')->with('error', $e->getMessage());
        }

        return redirect()->route('financeiro.ofx.index')->with('success', "Extrato importado: {$r['cobrancas']} cobrança(s) baixada(s), {$r['lancamentos']} lançamento(s) criado(s), {$r['ignoradas']} ignorada(s)"
            . ($r['repetidas'] ? ", {$r['repetidas']} já importada(s) antes" : '') . '.');
    }
}
