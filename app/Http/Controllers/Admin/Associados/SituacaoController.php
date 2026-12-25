<?php

namespace App\Http\Controllers\Admin\Associados;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Associado;
use App\Models\Situacao;
use App\Models\MovimentacaoAssociado;
use App\Exceptions\AprovacaoException;
use App\Services\AprovacaoService;
use App\Services\MovimentacaoAssociadoService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class SituacaoController extends Controller
{
    // Criar nova situacao
    public function store(Request $request)
    {
        $request->validate([
            'nome' => 'required|string|max:255',
        ]);

        Situacao::create([
            'nome' => $request->input('nome'),
        ]);

        return redirect()->back()->with('success', 'Situação criada com sucesso!');
    }

    /** Situações são etiquetas livres: marcar ou desmarcar INATIVO aqui não desfilia ninguém */
    public function update(Request $request, $associadoId)
    {
        // Verifica se o associado existe
        $associado = Associado::findOrFail($associadoId);

        // Id inexistente viraria erro de chave estrangeira (500); aqui vira mensagem
        $dados = $request->validate([
            'situacoes' => ['nullable', 'array'],
            'situacoes.*' => ['integer', 'exists:situacoes,id'],
        ], [
            'situacoes.*.exists' => 'Situação inválida.',
        ]);

        $associado->situacoes()->sync($dados['situacoes'] ?? []);

        return redirect()->back()->with('success', 'Situação atualizada com sucesso!');
    }

    /** Desfiliar é ação sensível: sem ser o presidente, vira pedido de autorização */
    public function desfiliar(Request $request, $associadoId, MovimentacaoAssociadoService $movimentacoes)
    {
        $associado = Associado::findOrFail($associadoId);

        if ($movimentacoes->estaDesfiliado($associado)) {
            return redirect()->back()->with('error', 'Este associado já está desfiliado.');
        }

        $dados = $request->validate([
            'desfiliacao_data' => ['required', 'date', 'before_or_equal:today'],
            'desfiliacao_motivo' => ['required', 'string', Rule::in(\App\Support\Opcoes::rotulos('motivo_desfiliacao'))],
            'desfiliacao_observacao' => ['nullable', 'string', 'max:500'],
        ], [
            'desfiliacao_data.required' => 'Informe a data da desfiliação.',
            'desfiliacao_data.before_or_equal' => 'A data da desfiliação não pode ser no futuro.',
            'desfiliacao_motivo.required' => 'Informe o motivo da desfiliação.',
            'desfiliacao_motivo.in' => 'Escolha um dos motivos da lista.',
        ]);

        try {
            $mensagem = app(AprovacaoService::class)->executarOuSolicitar(
                'associado_desfiliacao',
                Auth::user(),
                [
                    'associado_id' => $associado->id,
                    'data' => $dados['desfiliacao_data'],
                    'motivo' => $dados['desfiliacao_motivo'],
                    'observacao' => $dados['desfiliacao_observacao'] ?? null,
                ],
                "desfiliar {$associado->descricaoAuditoria()} ({$dados['desfiliacao_motivo']}, em "
                    . Carbon::parse($dados['desfiliacao_data'])->format('d/m/Y') . ')',
                $dados['desfiliacao_observacao'] ?? null
            );
        } catch (AprovacaoException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', $mensagem);
    }

    /** Volta ao quadro: depende de autorização, como a desfiliação (decisão do presidente em 24/12/2026) */
    public function refiliar(Request $request, $associadoId, MovimentacaoAssociadoService $movimentacoes)
    {
        $associado = Associado::findOrFail($associadoId);

        if (!$movimentacoes->estaDesfiliado($associado)) {
            return redirect()->back()->with('error', 'Este associado não está desfiliado.');
        }

        $dados = $request->validate([
            'refiliacao_data' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:' . $associado->desfiliado_em->toDateString()],
            'refiliacao_observacao' => ['nullable', 'string', 'max:500'],
        ], [
            'refiliacao_data.required' => 'Informe a data da refiliação.',
            'refiliacao_data.before_or_equal' => 'A data da refiliação não pode ser no futuro.',
            'refiliacao_data.after_or_equal' => 'A refiliação não pode ser antes da desfiliação.',
        ]);

        // Refiliar também depende de autorização (presidente ou quem ele delegar)
        try {
            $mensagem = app(AprovacaoService::class)->executarOuSolicitar(
                'associado_refiliacao',
                Auth::user(),
                [
                    'associado_id' => $associado->id,
                    'data' => $dados['refiliacao_data'],
                    'observacao' => $dados['refiliacao_observacao'] ?? null,
                ],
                "refiliar {$associado->descricaoAuditoria()} (em " . Carbon::parse($dados['refiliacao_data'])->format('d/m/Y') . ')',
                $dados['refiliacao_observacao'] ?? null
            );
        } catch (AprovacaoException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', $mensagem);
    }

    /** Situação militar (ativa, reserva, reformado): não tem relação com estar ou não filiado */
    public function militar(Request $request, $associadoId)
    {
        $associado = Associado::findOrFail($associadoId);
        $dados = $request->validate(['situacao_militar' => ['nullable', Rule::in(array_keys(\App\Support\Opcoes::de('situacao_militar')))]]);
        $associado->forceFill(['situacao_militar' => $dados['situacao_militar'] ?? null])->save(); // Auditavel registra

        return redirect()->back()->with('success', 'Situação militar atualizada.');
    }

    public function destroy($id)
    {
        $situacao = Situacao::findOrFail($id);

        $situacao->delete();

        return redirect()->back()->with('success', 'Situação excluída com sucesso!');
    }

    public function edit(Request $request, $id)
    {
        $situacao = Situacao::findOrFail($id);

        $request->validate([
            'nome' => 'required|string|max:255',
        ]);

        $situacao->update([
            'nome' => $request->input('nome'),
        ]);


        return redirect()->back()->with('success', 'Situação atualizada com sucesso!');
    }

}
