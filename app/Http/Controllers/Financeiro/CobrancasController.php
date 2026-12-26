<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\Cobranca;
use App\Models\CobrancaConfig;
use App\Models\CobrancaTipo;
use App\Models\FinanceiroCategoria;
use App\Models\FinanceiroContaBancaria;
use App\Models\Regional;
use App\Services\AuditoriaService;
use App\Services\Cobranca\CobrancaService;
use App\Support\Opcoes;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Financeiro → Cobranças: tipos e preços, cobranças individuais e em lote, baixa e integração bancária */
class CobrancasController extends Controller
{
    public function __construct(private CobrancaService $servico)
    {
    }

    public function index(Request $request)
    {
        $status = $request->query('status', 'pendente');
        $q = Cobranca::with(['associado', 'tipo'])
            ->when($status === 'vencida', fn ($q) => $q->where('status', 'pendente')->whereDate('vencimento', '<', now()->toDateString()))
            ->when(in_array($status, ['pendente', 'paga', 'cancelada'], true), fn ($q) => $q->where('status', $status))
            ->when($request->filled('tipo_id'), fn ($q) => $q->where('tipo_id', $request->integer('tipo_id')))
            ->when($request->filled('competencia'), fn ($q) => $q->whereDate('competencia', $request->input('competencia') . '-01'))
            ->when($request->filled('busca'), function ($q) use ($request) {
                $b = trim((string) $request->input('busca'));
                $q->where(fn ($q) => $q->where('numero', 'like', "%{$b}%")->orWhereHas('associado', fn ($a) => $a->withoutGlobalScopes()
                    ->where('nome', 'like', "%{$b}%")->orWhere('cpf', 'like', '%' . preg_replace('/\D/', '', $b) . '%')));
            });

        return view('financeiro.cobrancas.index', [
            'cobrancas' => $q->orderByDesc('id')->paginate(30)->withQueryString(),
            'status' => $status,
            'tipos' => CobrancaTipo::orderBy('nome')->get(),
            'regionais' => Regional::orderBy('nome')->get(),
            'config' => CobrancaConfig::atual(),
            'totais' => [
                'aberto' => Cobranca::where('status', 'pendente')->sum('valor'),
                'vencido' => Cobranca::where('status', 'pendente')->whereDate('vencimento', '<', now()->toDateString())->sum('valor'),
                'recebido_mes' => Cobranca::where('status', 'paga')->whereDate('pago_em', '>=', now()->startOfMonth()->toDateString())->sum('valor_pago'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'associado' => ['required', 'string', 'max:120'],
            'tipo_id' => ['required', 'exists:cobranca_tipos,id'],
            'valor' => ['nullable', 'numeric', 'min:0.01', 'max:999999'],
            'vencimento' => ['nullable', 'date'],
            'competencia' => ['nullable', 'date_format:Y-m'],
            'descricao' => ['nullable', 'string', 'max:300'],
        ]);
        $digitos = preg_replace('/\D/', '', $d['associado']);
        $a = Associado::query()->whereNull('desfiliado_em')->where(fn ($q) => $q->where('matricula', $d['associado'])
            ->when(strlen($digitos) === 11, fn ($q) => $q->orWhere('cpf', $digitos)->orWhere('cpf', vsprintf('%s%s%s.%s%s%s.%s%s%s-%s%s', str_split($digitos)))))->first();
        if (!$a) {
            return back()->withInput()->with('error', 'Associado não encontrado no quadro. Digite o CPF (11 números) ou a matrícula.');
        }
        try {
            $c = $this->servico->criar($request->user(), $a, CobrancaTipo::findOrFail($d['tipo_id']), [
                'valor' => $d['valor'] ?? null, 'vencimento' => $d['vencimento'] ?? null, 'descricao' => $d['descricao'] ?? null,
                'competencia' => !empty($d['competencia']) ? $d['competencia'] . '-01' : null,
            ]);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('cobrancas.show', $c)->with('success', "Cobrança {$c->numero} criada para {$a->nome}." . ($c->erro_provedor ? ' Atenção: ' . $c->erro_provedor : ''));
    }

    public function lote(Request $request)
    {
        $d = $request->validate([
            'tipo_id' => ['required', 'exists:cobranca_tipos,id'],
            'competencia' => ['nullable', 'date_format:Y-m'],
            'vencimento' => ['nullable', 'date'],
            'valor' => ['nullable', 'numeric', 'min:0.01'],
            'regional_id' => ['nullable', 'exists:regionais,id'],
            'situacao_militar' => ['nullable', Rule::in(array_keys(Opcoes::de('situacao_militar')))],
            'sem_folha' => ['nullable', 'boolean'],
        ]);
        $r = $this->servico->gerarLote($request->user(), CobrancaTipo::findOrFail($d['tipo_id']), [
            'competencia' => !empty($d['competencia']) ? $d['competencia'] . '-01' : null] + $d);
        $puladas = collect($r['puladas'])->map(fn ($n, $m) => "{$n} ({$m})")->implode(', ');

        return redirect()->route('cobrancas.index')->with('success', "{$r['criadas']} cobrança(s) criada(s)." . ($puladas ? " Não geradas: {$puladas}." : ''));
    }

    public function show(Cobranca $cobranca)
    {
        return view('financeiro.cobrancas.show', ['c' => $cobranca->load(['associado', 'tipo']), 'formas' => CobrancaTipo::FORMAS]);
    }

    public function baixar(Request $request, Cobranca $cobranca)
    {
        $d = $request->validate(['pago_em' => ['required', 'date', 'before_or_equal:today'], 'valor_pago' => ['required', 'numeric', 'min:0.01'],
            'forma' => ['required', Rule::in(array_keys(CobrancaTipo::FORMAS) + ['dinheiro' => 'dinheiro'])]]);
        try {
            $this->servico->baixar($cobranca, $d, $request->user(), 'manual');
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Baixa registrada: o pagamento entrou no financeiro e o associado foi avisado.');
    }

    public function cancelar(Request $request, Cobranca $cobranca)
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:200']]);
        try {
            $this->servico->cancelar($request->user(), $cobranca, $d['motivo']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Cobrança cancelada.');
    }

    public function reenviar(Cobranca $cobranca)
    {
        abort_unless($cobranca->status === 'pendente', 422);
        $this->servico->registrarNoProvedor($cobranca);

        return back()->with($cobranca->fresh()->erro_provedor ? 'error' : 'success', $cobranca->fresh()->erro_provedor ?: 'Cobrança registrada no provedor.');
    }

    // ---------- Configuração: provedor, Pix, transferência, tipos e preços ----------

    public function config()
    {
        return view('financeiro.cobrancas.config', [
            'cfg' => CobrancaConfig::atual(), 'tipos' => CobrancaTipo::orderBy('nome')->get(),
            'categorias' => FinanceiroCategoria::where('tipo', 'receita')->orderBy('nome')->get(),
            'contas' => FinanceiroContaBancaria::orderBy('nome')->get(),
            'temChaveAsaas' => filled(config('services.asaas.key')), 'temTokenAsaas' => filled(config('services.asaas.webhook_token')),
            'temN8n' => filled(config('services.n8n.webhook_cobranca')),
        ]);
    }

    public function salvarConfig(Request $request, AuditoriaService $auditoria)
    {
        $d = $request->validate([
            'provedor' => ['required', Rule::in(array_keys(CobrancaConfig::PROVEDORES))],
            'ambiente' => ['required', Rule::in(['sandbox', 'producao'])],
            'associado_ve' => ['nullable', 'boolean'],
            'pix_chave' => ['nullable', 'string', 'max:120'],
            'pix_recebedor' => ['nullable', 'string', 'max:60'],
            'pix_cidade' => ['nullable', 'string', 'max:30'],
            'dados_transferencia' => ['nullable', 'string', 'max:1000'],
            'instrucoes' => ['nullable', 'string', 'max:2000'],
            'conta_bancaria_id' => ['nullable', 'exists:financeiro_contas_bancarias,id'],
        ]);
        $cfg = CobrancaConfig::atual();
        $antes = $cfg->only(['provedor', 'ambiente', 'pix_chave']);
        $cfg->update($d + ['associado_ve' => (bool) ($d['associado_ve'] ?? false)]);
        $auditoria->registrar('configuracao_alterada', ['recurso_tipo' => 'CobrancaConfig', 'recurso_id' => $cfg->id,
            'recurso_descricao' => 'Cobranças: ' . json_encode(['antes' => $antes, 'depois' => $cfg->only(array_keys($antes))], JSON_UNESCAPED_UNICODE)]);

        return back()->with('success', 'Configuração das cobranças salva.');
    }

    public function salvarTipo(Request $request, AuditoriaService $auditoria, ?CobrancaTipo $tipo = null)
    {
        $d = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'descricao' => ['nullable', 'string', 'max:300'],
            'valor' => ['required', 'numeric', 'min:0', 'max:999999'],
            'recorrencia' => ['required', Rule::in(['mensal', 'unica'])],
            'gera_mensalidade' => ['nullable', 'boolean'],
            'categoria_id' => ['nullable', 'exists:financeiro_categorias,id'],
            'dia_vencimento' => ['required', 'integer', 'min:1', 'max:28'],
            'formas' => ['array'], 'formas.*' => [Rule::in(array_keys(CobrancaTipo::FORMAS))],
            'multa_percentual' => ['nullable', 'numeric', 'min:0', 'max:2'],
            'juros_mes_percentual' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'ativo' => ['nullable', 'boolean'],
        ], ['multa_percentual.max' => 'A multa por atraso não pode passar de 2% (Código de Defesa do Consumidor).', 'juros_mes_percentual.max' => 'Juros de até 1% ao mês.']);
        $dados = $d + ['gera_mensalidade' => (bool) ($d['gera_mensalidade'] ?? false), 'ativo' => (bool) ($d['ativo'] ?? false),
            'formas' => $d['formas'] ?? [], 'multa_percentual' => $d['multa_percentual'] ?? 0, 'juros_mes_percentual' => $d['juros_mes_percentual'] ?? 0];
        $antes = $tipo?->exists ? (float) $tipo->valor : null;
        $tipo = $tipo?->exists ? tap($tipo)->update($dados) : CobrancaTipo::create($dados);
        $auditoria->registrar('configuracao_alterada', ['recurso_tipo' => 'CobrancaTipo', 'recurso_id' => $tipo->id,
            'recurso_descricao' => "Tipo de cobrança \"{$tipo->nome}\": R$ " . number_format((float) $tipo->valor, 2, ',', '.') . ($antes !== null && $antes !== (float) $tipo->valor ? ' (antes R$ ' . number_format($antes, 2, ',', '.') . ')' : '')]);

        return back()->with('success', "Tipo \"{$tipo->nome}\" salvo. O preço novo vale para as próximas cobranças.");
    }
}
