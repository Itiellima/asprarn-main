<?php

namespace App\Http\Controllers\Admin\Controle;

use App\Exceptions\AprovacaoException;
use App\Http\Controllers\Controller;
use App\Models\Aprovacao;
use App\Services\AprovacaoService;
use Illuminate\Http\Request;

/**
 * Pedidos de autorização.
 * Quem pode decidir (presidente, delegado ou, no cargo do CF, o presidente do CF) vê e decide os pedidos
 * desses tipos, confirmando a senha. Os demais veem os próprios pedidos.
 */
class AprovacaoController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $servico = app(AprovacaoService::class);
        $decide = $servico->tiposQueDecide($user);
        $ehPresidente = $user->autorizaSozinho();
        $status = $request->input('status', Aprovacao::PENDENTE);

        $aprovacoes = Aprovacao::query()
            ->with(['solicitante:id,name', 'decisor:id,name'])
            // Presidência (supervisão de todos os órgãos, Estatuto art. 33, "e" e "f") e admin veem todos os pedidos; os demais, os seus e os que decidem
            ->unless($user->hasAnyRole(['admin', 'presidente', 'presidente_deliberativo']), fn ($q) => $q->where(fn ($q) => $q->where('solicitado_por', $user->id)->orWhereIn('tipo', $decide)))
            ->when($status !== 'todas', fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('controle.aprovacoes.index', [
            'aprovacoes' => $aprovacoes,
            'ehPresidente' => $ehPresidente,
            'decide' => $decide,
            'delegacoes' => $ehPresidente
                ? \App\Models\AprovacaoDelegacao::ativas()->with('user:id,name')->get()->groupBy('user_id')
                : collect(),
            'status' => $status,
            'existePresidente' => app(AprovacaoService::class)->existePresidente(),
        ]);
    }

    /** O presidente escolhe quem autoriza o quê no lugar dele */
    public function delegar(Request $request, AprovacaoService $servico)
    {
        $dados = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'tipos' => ['nullable', 'array'],
            'tipos.*' => ['string'],
            'observacao' => ['nullable', 'string', 'max:255'],
        ], ['user_id.required' => 'Escolha o usuário.']);

        try {
            $servico->delegar($request->user(), \App\Models\User::findOrFail($dados['user_id']), $dados['tipos'] ?? [], $dados['observacao'] ?? null);
        } catch (AprovacaoException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', empty($dados['tipos']) ? 'Delegação retirada.' : 'Delegação salva.');
    }

    public function aprovar(Request $request, Aprovacao $aprovacao, AprovacaoService $servico)
    {
        $dados = $request->validate(['motivo' => ['nullable', 'string', 'max:1000']]);

        try {
            $servico->aprovar($aprovacao, $request->user(), $dados['motivo'] ?? null);
        } catch (AprovacaoException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Autorizado e executado: ' . $aprovacao->descricao . '.');
    }

    public function recusar(Request $request, Aprovacao $aprovacao, AprovacaoService $servico)
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'max:1000']], [
            'motivo.required' => 'Informe o motivo da recusa.',
        ]);

        try {
            $servico->recusar($aprovacao, $request->user(), $dados['motivo']);
        } catch (AprovacaoException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pedido recusado.');
    }

    public function cancelar(Request $request, Aprovacao $aprovacao, AprovacaoService $servico)
    {
        try {
            $servico->cancelar($aprovacao, $request->user());
        } catch (AprovacaoException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pedido cancelado.');
    }

    /** Conferência dos dados do pedido de filiação feito no site, antes de autorizar ou recusar */
    public function filiacao(Request $request, \App\Models\PedidoFiliacao $pedido, AprovacaoService $servico)
    {
        abort_unless($servico->podeDecidir($request->user(), 'associado_filiacao') || $request->user()->hasAnyRole(['presidente', 'presidente_deliberativo', 'admin']), 403);

        return view('controle.aprovacoes.filiacao', [
            'pedido' => $pedido,
            'aprovacao' => \App\Models\Aprovacao::where('tipo', 'associado_filiacao')->where('alvo_id', $pedido->id)->latest('id')->first(),
        ]);
    }
}
