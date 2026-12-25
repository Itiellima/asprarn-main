<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\Cobranca;
use App\Models\ContadorConfig;
use App\Models\FinanceiroContaBancaria;
use App\Models\FolhaConsignacao;
use App\Models\PrestacaoContas;
use App\Models\User;
use App\Services\AuditoriaService;
use App\Services\Financeiro\ExportacaoFinanceiraService;
use App\Services\Financeiro\RelatorioFinanceiroService;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Área do contador (só leitura) e a tela em que a ASPRA escolhe o que ele vê.
 * Nada aqui altera dados. CPF nunca aparece; nomes de associados só se a ASPRA marcar.
 */
class ContadorController extends Controller
{
    public function __construct(private ExportacaoFinanceiraService $exportacao, private RelatorioFinanceiroService $relatorio)
    {
    }

    private function periodo(Request $request): array
    {
        $de = Carbon::parse($request->query('de', now()->subMonthNoOverflow()->startOfMonth()->toDateString()))->startOfDay();
        $ate = Carbon::parse($request->query('ate', $de->copy()->endOfMonth()->toDateString()))->startOfDay();
        if ($ate->lt($de) || $de->diffInDays($ate) > 400) {
            $ate = $de->copy()->endOfMonth();
        }

        return [$de, $ate];
    }

    private function cfg(): ContadorConfig
    {
        return ContadorConfig::atual();
    }

    public function index(Request $request)
    {
        [$de, $ate] = $this->periodo($request);

        return view('contador.index', ['cfg' => $this->cfg(), 'de' => $de, 'ate' => $ate, 'resumo' => $this->cfg()->pode('relatorios') || $this->cfg()->pode('lancamentos') ? $this->relatorio->resumo($de, $ate) : null]);
    }

    public function lancamentos(Request $request)
    {
        [$de, $ate] = $this->periodo($request);
        $conta = $request->integer('conta_id') ?: null;

        return view('contador.lancamentos', ['cfg' => $this->cfg(), 'de' => $de, 'ate' => $ate, 'contas' => FinanceiroContaBancaria::orderBy('nome')->get(), 'conta' => $conta,
            'lancamentos' => $this->exportacao->lancamentos($de, $ate, $conta, $this->cfg()->mostrar_nomes)]);
    }

    public function extrato(Request $request)
    {
        [$de, $ate] = $this->periodo($request);
        $conta = $request->integer('conta_id') ?: null;

        return view('contador.extrato', ['cfg' => $this->cfg(), 'de' => $de, 'ate' => $ate, 'contas' => FinanceiroContaBancaria::orderBy('nome')->get(), 'conta' => $conta,
            'resumo' => $this->relatorio->resumo($de, $ate),
            'movimentos' => $this->exportacao->lancamentos($de, $ate, $conta, $this->cfg()->mostrar_nomes, true)]);
    }

    public function relatorios(Request $request)
    {
        [$de, $ate] = $this->periodo($request);

        return view('contador.relatorios', ['cfg' => $this->cfg(), 'de' => $de, 'ate' => $ate, 'resumo' => $this->relatorio->resumo($de, $ate),
            'fluxo' => $this->relatorio->fluxoDeCaixa((int) $de->year), 'ano' => (int) $de->year]);
    }

    public function cobrancas(Request $request)
    {
        [$de, $ate] = $this->periodo($request);
        $base = Cobranca::query()->whereBetween('vencimento', [$de->toDateString(), $ate->toDateString()]);

        return view('contador.cobrancas', ['cfg' => $this->cfg(), 'de' => $de, 'ate' => $ate,
            'totais' => (clone $base)->selectRaw('status, count(*) n, sum(valor) total, sum(valor_pago) pago')->groupBy('status')->get()->keyBy('status'),
            'cobrancas' => (clone $base)->with(['tipo', 'associado'])->orderBy('vencimento')->paginate(50)->withQueryString()]);
    }

    public function folhas()
    {
        return view('contador.folhas', ['cfg' => $this->cfg(), 'folhas' => FolhaConsignacao::orderByDesc('competencia')->limit(36)->get()]);
    }

    public function prestacoes()
    {
        return view('contador.prestacoes', ['cfg' => $this->cfg(), 'prestacoes' => PrestacaoContas::orderByDesc('competencia')->limit(36)->get()]);
    }

    // ---------- Configuração (Presidência e financeiro) ----------

    public function config()
    {
        return view('financeiro.contador.config', ['cfg' => $this->cfg(),
            'contadores' => User::role('contador')->orderBy('name')->get()]);
    }

    public function salvarConfig(Request $request, AuditoriaService $auditoria)
    {
        $d = $request->validate(['areas' => ['array'], 'areas.*' => [Rule::in(array_keys(ContadorConfig::AREAS))], 'mostrar_nomes' => ['nullable', 'boolean'],
            'validade' => ['array'], 'validade.*' => ['nullable', 'date']]);
        $cfg = $this->cfg();
        $antes = $cfg->only(['areas', 'mostrar_nomes']);
        $cfg->update(['areas' => array_values($d['areas'] ?? []), 'mostrar_nomes' => (bool) ($d['mostrar_nomes'] ?? false)]);
        foreach ($d['validade'] ?? [] as $userId => $data) {
            $u = User::role('contador')->find($userId);
            $u?->forceFill(['acesso_expira_em' => $data ?: null])->save();
        }
        $auditoria->registrar('configuracao_alterada', ['recurso_tipo' => 'ContadorConfig', 'recurso_id' => $cfg->id,
            'recurso_descricao' => 'Acesso do contador: ' . json_encode(['antes' => $antes, 'depois' => $cfg->only(['areas', 'mostrar_nomes'])], JSON_UNESCAPED_UNICODE)]);

        return back()->with('success', 'Acesso do contador salvo.');
    }
}
