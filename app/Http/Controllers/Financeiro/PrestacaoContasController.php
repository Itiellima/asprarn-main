<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Models\FinanceiroLancamento;
use App\Models\PrestacaoAssinatura;
use App\Models\PrestacaoContas;
use App\Models\PrestacaoEsclarecimento;
use App\Models\User;
use App\Services\Financeiro\PrestacaoContasService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Prestação de contas mensal: a tesouraria prepara e envia; o Conselho Fiscal pergunta, vota e assina;
 * o presidente dá ciência. Cada ação confere o perfil de quem está fazendo.
 */
class PrestacaoContasController extends Controller
{
    private const TESOURARIA = ['presidente', 'presidente_deliberativo', 'admin', 'financeiro'];

    /** Conselheiro fiscal (sem cargo na tesouraria/presidência) só vê prestação concluída e remetida */
    private function soEnviadas(Request $request): bool
    {
        return !$request->user()->hasAnyRole(self::TESOURARIA) && $request->user()->hasRole('conselho_fiscal');
    }

    private function exigirVisivel(Request $request, PrestacaoContas $p): void
    {
        abort_if($this->soEnviadas($request) && !in_array($p->status, PrestacaoContas::VISIVEIS_AO_CONSELHO, true), 403,
            'O Conselho Fiscal acessa a prestação de contas depois que ela é concluída e remetida pela Diretoria.');
    }

    public function index(Request $request)
    {
        $prestacoes = PrestacaoContas::when($this->soEnviadas($request), fn ($q) => $q->whereIn('status', PrestacaoContas::VISIVEIS_AO_CONSELHO))
            ->withCount(['assinaturasValidas as votos_count' => fn ($q) => $q->where('papel', 'conselheiro')])
            ->orderByDesc('competencia')
            ->paginate(24);

        return view('prestacoes.index', [
            'prestacoes' => $prestacoes,
            'ehTesouraria' => $request->user()->hasAnyRole(self::TESOURARIA),
            'conselheiros' => User::role('conselho_fiscal')->orderBy('name')->get(['id', 'name']),
            'sugestao' => now()->subMonthNoOverflow()->format('Y-m'),
        ]);
    }

    public function preparar(Request $request, PrestacaoContasService $servico)
    {
        $this->exigirTesouraria($request);

        $dados = $request->validate([
            'competencia' => ['required', 'date_format:Y-m'],
            'nota_tesouraria' => ['nullable', 'string', 'max:3000'],
        ]);

        try {
            // O "!" põe no dia 1º: sem ele, no dia 31, "novembro" vira 31/11 e o PHP passa para dezembro
            $prestacao = $servico->preparar(Carbon::createFromFormat('!Y-m', $dados['competencia'])->startOfMonth(), $request->user(), $dados['nota_tesouraria'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('prestacoes.show', $prestacao)->with('success', 'Números do mês atualizados. Confira e envie ao Conselho Fiscal.');
    }

    public function show(Request $request, PrestacaoContas $prestacao, PrestacaoContasService $servico)
    {
        $this->exigirVisivel($request, $prestacao);
        $prestacao->load(['assinaturas', 'esclarecimentos.autor:id,name', 'esclarecimentos.respondente:id,name', 'preparador:id,name', 'enviador:id,name']);

        $user = $request->user();
        $mes = $prestacao->competencia->copy()->startOfMonth();

        // Lançamentos pagos no mês: despesas uma a uma; receitas de mensalidade agrupadas (são centenas)
        $lancamentos = FinanceiroLancamento::pagos()
            ->with('conta:id,nome')
            ->whereIn('tipo', ['receita', 'despesa'])
            ->whereDate('data_pagamento', '>=', $mes->toDateString())
            ->whereDate('data_pagamento', '<=', $mes->copy()->endOfMonth()->toDateString())
            ->orderBy('data_pagamento')
            ->get();

        $jaVotou = $prestacao->assinaturas->whereNull('invalidada_em')->whereIn('papel', ['conselheiro', 'presidente_cf'])->contains('user_id', $user->id);
        $prestacao->load('ajustes.encerrador:id,name');

        return view('prestacoes.show', [
            'p' => $prestacao,
            'despesas' => $lancamentos->where('tipo', 'despesa')->values(),
            'receitasAvulsas' => $lancamentos->where('tipo', 'receita')->whereNotIn('origem', [FinanceiroLancamento::ORIGEM_PAGAMENTO])->values(),
            'receitasAssociados' => $lancamentos->where('tipo', 'receita')->where('origem', FinanceiroLancamento::ORIGEM_PAGAMENTO)
                ->groupBy(fn ($l) => $l->categoria_nome ?: 'Sem categoria')
                ->map(fn ($g) => ['qtd' => $g->count(), 'valor' => $g->sum('valor')]),
            'divergente' => $servico->divergente($prestacao),
            'ehTesouraria' => $user->hasAnyRole(self::TESOURARIA),
            'ehConselheiro' => $user->hasRole('conselho_fiscal'),
            'votaNoConselho' => $user->votaNoConselho(),
            'presideConselho' => $user->presideConselho(),
            'apuracao' => $servico->apuracao($prestacao),
            'votantes' => $servico->votantes(),
            'alteracoesAjustes' => $prestacao->ajustes->mapWithKeys(fn ($a) => [$a->id => $servico->alteracoesDoAjuste($a)]),
            'podeAjustar' => $user->hasAnyRole(['financeiro', 'presidente', 'presidente_deliberativo']),
            'ehPresidente' => $user->hasRole('presidente'),
            'podeCoassinar' => $prestacao->aguardandoCoassinatura()
                && !$prestacao->assinaturasValidas()->where('user_id', $user->id)->exists()
                && collect($prestacao->assinaturasEnvioPendentes())->contains(fn ($p) => $user->hasRole(PrestacaoContas::ASSINATURAS_ENVIO[$p]['perfil'])),
            'jaVotou' => $jaVotou,
        ]);
    }

    public function enviar(Request $request, PrestacaoContas $prestacao, PrestacaoContasService $servico)
    {
        $this->exigirTesouraria($request);
        $dados = $request->validate(['senha' => ['required', 'string']], ['senha.required' => 'Digite sua senha para assinar o envio.']);

        try {
            $enviada = $servico->enviar($prestacao, $request->user(), $dados['senha']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $enviada
            ? 'Segunda assinatura registrada. A prestação foi enviada ao Conselho Fiscal.'
            : 'Assinatura registrada e mês travado. Falta a assinatura do ' . collect($prestacao->fresh()->assinaturasEnvioPendentes())->map(fn ($p) => PrestacaoContas::ASSINATURAS_ENVIO[$p]['nome'])->join(' e ') . ' para enviar ao Conselho Fiscal.');
    }

    public function perguntar(Request $request, PrestacaoContas $prestacao, PrestacaoContasService $servico)
    {
        $this->exigirVisivel($request, $prestacao);
        $dados = $request->validate(['pergunta' => ['required', 'string', 'max:3000']]);

        return $this->executar(fn () => $servico->perguntar($prestacao, $request->user(), $dados['pergunta']),
            'Pergunta enviada à tesouraria.');
    }

    public function responder(Request $request, PrestacaoEsclarecimento $esclarecimento, PrestacaoContasService $servico)
    {
        $this->exigirTesouraria($request);
        $dados = $request->validate(['resposta' => ['required', 'string', 'max:3000']]);

        return $this->executar(fn () => $servico->responder($esclarecimento, $request->user(), $dados['resposta']), 'Resposta registrada.');
    }

    public function votar(Request $request, PrestacaoContas $prestacao, PrestacaoContasService $servico)
    {
        $this->exigirVisivel($request, $prestacao);
        $dados = $request->validate([
            'voto' => ['required', 'string'],
            'parecer' => ['nullable', 'string', 'max:5000'],
            'senha' => ['required', 'string'],
        ], ['senha.required' => 'Digite sua senha para assinar o voto.']);

        return $this->executar(fn () => $servico->votar($prestacao, $request->user(), $dados['voto'], $dados['parecer'] ?? null, $dados['senha']),
            'Voto registrado e assinado.');
    }

    public function votarPresidenteConselho(Request $request, PrestacaoContas $prestacao, PrestacaoContasService $servico)
    {
        $this->exigirVisivel($request, $prestacao);
        $dados = $request->validate([
            'voto' => ['required', 'string'],
            'parecer' => ['nullable', 'string', 'max:5000'],
            'senha' => ['required', 'string'],
        ]);

        return $this->executar(fn () => $servico->votarPresidenteConselho($prestacao, $request->user(), $dados['voto'], $dados['parecer'] ?? null, $dados['senha']),
            'Manifestação do presidente do Conselho registrada e assinada.');
    }

    public function liberarAjuste(Request $request, PrestacaoContas $prestacao, PrestacaoContasService $servico)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:10', 'max:2000']], [
            'motivo.required' => 'Informe o motivo do ajuste.',
            'motivo.min' => 'Descreva o motivo do ajuste com mais detalhes.',
        ]);

        return $this->executar(fn () => $servico->liberarAjuste($prestacao, $request->user(), $dados['motivo']),
            'Ajuste liberado: os lançamentos deste mês podem ser corrigidos. Tudo o que for alterado fica registrado na auditoria. Encerre o ajuste ao terminar.');
    }

    public function encerrarAjuste(Request $request, PrestacaoContas $prestacao, PrestacaoContasService $servico)
    {
        $dados = $request->validate(['senha' => ['required', 'string']], ['senha.required' => 'Digite sua senha para assinar o encerramento.']);

        try {
            $mudou = $servico->encerrarAjuste($prestacao, $request->user(), $dados['senha']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $mudou
            ? 'Ajuste encerrado. Os números mudaram: a prestação foi atualizada, sua assinatura foi registrada e falta a segunda assinatura (Presidente Executivo e Diretor Financeiro) para voltar ao Conselho Fiscal.'
            : 'Ajuste encerrado sem mudança nos números. O mês está travado de novo.');
    }

    public function ciencia(Request $request, PrestacaoContas $prestacao, PrestacaoContasService $servico)
    {
        $dados = $request->validate(['senha' => ['required', 'string']]);

        return $this->executar(fn () => $servico->cienciaPresidente($prestacao, $request->user(), $dados['senha']), 'Ciência do presidente registrada.');
    }

    public function reabrir(Request $request, PrestacaoContas $prestacao, PrestacaoContasService $servico)
    {
        $this->exigirTesouraria($request);
        $dados = $request->validate(['motivo' => ['required', 'string', 'max:1000']], ['motivo.required' => 'Informe o motivo da reabertura.']);

        return $this->executar(fn () => $servico->reabrir($prestacao, $request->user(), $dados['motivo']),
            'Prestação reaberta para correção. As assinaturas anteriores ficaram registradas como invalidadas.');
    }

    public function imprimir(Request $request, PrestacaoContas $prestacao)
    {
        $this->exigirVisivel($request, $prestacao);
        $prestacao->load('assinaturas');

        return view('prestacoes.imprimir', ['p' => $prestacao]);
    }

    /** Página pública de conferência: confirma que a assinatura existe, sem mostrar valores */
    public function verificar(string $codigo)
    {
        $assinatura = PrestacaoAssinatura::where('codigo', strtoupper($codigo))->first();

        return view('prestacoes.verificar', [
            'assinatura' => $assinatura,
            'prestacao' => $assinatura ? PrestacaoContas::find($assinatura->prestacao_id) : null,
            'codigo' => strtoupper($codigo),
        ]);
    }

    private function executar(callable $acao, string $sucesso)
    {
        try {
            $acao();
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', $sucesso);
    }

    private function exigirTesouraria(Request $request): void
    {
        abort_unless($request->user()->hasAnyRole(self::TESOURARIA), 403, 'Somente a tesouraria (financeiro), o admin ou o presidente.');
    }
}
