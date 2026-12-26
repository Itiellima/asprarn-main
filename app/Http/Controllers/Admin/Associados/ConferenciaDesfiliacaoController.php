<?php

namespace App\Http\Controllers\Admin\Associados;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\MovimentacaoAssociado;
use App\Services\AprovacaoService;
use App\Services\MovimentacaoAssociadoService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Conferência, um por um, de quem a carga inicial marcou como desfiliado por estar com a situação INATIVO
 * (que também marca o militar da reserva ou reformado). Faz quem pode autorizar desfiliações:
 * o presidente ou quem ele delegou para isso.
 */
class ConferenciaDesfiliacaoController extends Controller
{
    public function __construct(private MovimentacaoAssociadoService $movimentacoes)
    {
    }

    public function index(Request $request)
    {
        $this->exigirPermissao($request);
        $q = trim((string) $request->q);

        return view('associado.conferencia-desfiliacoes', [
            'lista' => $this->movimentacoes->paraConferir()
                ->when($q !== '', fn ($c) => $c->whereHas('associado', fn ($a) => $a->withoutGlobalScope('regional')
                    ->where('nome', 'like', "%{$q}%")->orWhere('cpf', preg_replace('/\D/', '', $q) ?: '-')))
                ->paginate(30)->withQueryString(),
            'total' => MovimentacaoAssociado::where('conferir', true)->count(),
            'conferidos' => MovimentacaoAssociado::where('origem', 'historico')->where('tipo', 'desfiliacao')->whereNotNull('conferido_em')->count(),
        ]);
    }

    public function confirmar(Request $request, MovimentacaoAssociado $movimentacao)
    {
        $this->exigirPermissao($request);
        $d = $request->validate(['motivo' => ['nullable', Rule::in(\App\Support\Opcoes::rotulos('motivo_desfiliacao'))]]);

        return $this->executar(fn () => $this->movimentacoes->confirmarDesfiliacao($movimentacao, $request->user(), $d['motivo'] ?? null),
            'Desfiliação confirmada.');
    }

    public function manter(Request $request, MovimentacaoAssociado $movimentacao)
    {
        $this->exigirPermissao($request);
        $d = $request->validate(['situacao_militar' => ['nullable', Rule::in(array_keys(\App\Support\Opcoes::de('situacao_militar')))]]);

        return $this->executar(fn () => $this->movimentacoes->manterNoQuadro($movimentacao, $d['situacao_militar'] ?? null, $request->user()),
            'Mantido no quadro de associados.');
    }

    private function exigirPermissao(Request $request): void
    {
        abort_unless(app(AprovacaoService::class)->podeDecidir($request->user(), 'associado_desfiliacao'), 403,
            'Só o presidente ou quem ele delegou para autorizar desfiliações faz esta conferência.');
    }

    private function executar(callable $acao, string $msg)
    {
        try {
            $acao();
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $msg);
    }
}
