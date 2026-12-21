<?php

namespace App\Http\Controllers\Admin\Controle;

use App\Exceptions\AprovacaoException;
use App\Http\Controllers\Controller;
use App\Models\Aprovacao;
use App\Services\AprovacaoService;
use Illuminate\Http\Request;

/**
 * Pedidos de autorização ao presidente.
 * O presidente vê todos e decide (confirmando a senha). Os demais veem os próprios pedidos.
 */
class AprovacaoController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $ehPresidente = $user->hasRole('presidente');
        $status = $request->input('status', Aprovacao::PENDENTE);

        $aprovacoes = Aprovacao::query()
            ->with(['solicitante:id,name', 'decisor:id,name'])
            ->unless($ehPresidente || $user->hasRole('admin'), fn ($q) => $q->where('solicitado_por', $user->id))
            ->when($status !== 'todas', fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('controle.aprovacoes.index', [
            'aprovacoes' => $aprovacoes,
            'ehPresidente' => $ehPresidente,
            'status' => $status,
            'existePresidente' => app(AprovacaoService::class)->existePresidente(),
        ]);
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
}
