<?php

namespace App\Http\Controllers\Atendimento;

use App\Http\Controllers\Controller;
use App\Models\AtendimentoPedido;
use App\Models\Notificacao;
use Illuminate\Http\Request;

/** Pedidos de atendimento que os associados fazem pela Minha Página (a secretaria marca na agenda) */
class PedidosAtendimentoController extends Controller
{
    public function index()
    {
        return view('atendimentos.pedidos', [
            'pendentes' => AtendimentoPedido::with('associado.contato')->where('status', 'pendente')->oldest()->get(),
            'recentes' => AtendimentoPedido::with(['associado', 'atendimento'])->where('status', '!=', 'pendente')->latest('updated_at')->limit(20)->get(),
        ]);
    }

    public function responder(Request $request, AtendimentoPedido $pedido)
    {
        $d = $request->validate(['resposta' => ['required', 'string', 'min:5', 'max:500']]);
        abort_unless($pedido->status === 'pendente', 422);
        $pedido->update(['status' => 'cancelado', 'resposta' => $d['resposta'], 'tratado_por' => $request->user()->id]);
        Notificacao::create(['associado_id' => $pedido->associado_id, 'titulo' => 'Seu pedido de atendimento', 'mensagem' => $d['resposta'], 'lida' => false]);

        return back()->with('success', 'Resposta enviada ao associado.');
    }
}
