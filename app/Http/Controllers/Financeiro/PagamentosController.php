<?php

namespace App\Http\Controllers\Financeiro;

use App\Http\Controllers\Controller;
use App\Helpers\DinheiroHelper;
use App\Helpers\MesReferenciaHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Associado;
use App\Models\Pagamento;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Pagamentos dos associados (mensalidades). Cada pagamento mantém sozinho a
 * receita correspondente no financeiro (ver Pagamento::booted).
 * A importação por CSV fica no ImportarPagamentosController.
 */
class PagamentosController extends Controller
{
    public function show($associadoId)
    {
        $associado = Associado::findOrFail($associadoId);

        $pagamentos = $associado->pagamentos()
            ->orderBy('data_pagamento', 'desc')
            ->paginate(10);

        return view('pagamentos.show', compact('pagamentos', 'associado'));
    }

    public function edit($pagamentoId)
    {
        $pagamento = Pagamento::findOrFail($pagamentoId);

        return view('pagamentos.edit', compact('pagamento'));
    }

    public function update(Request $request, $pagamentoId)
    {
        $pagamento = Pagamento::findOrFail($pagamentoId);

        $dados = $this->validarFormulario($request, $pagamento->associado_id, $pagamento->id);

        try {
            DB::transaction(fn () => $pagamento->update($dados));
        } catch (DomainException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('pagamentos.show', $pagamento->associado_id)->with('success', 'Pagamento atualizado com sucesso.');
    }

    public function create($associadoId)
    {
        $associado = Associado::findOrFail($associadoId);

        $pagamento = new Pagamento();

        return view('pagamentos.create', compact('associado', 'pagamento'));
    }

    public function store(Request $request, $associadoId)
    {
        $user = Auth::user();
        $associado = Associado::findOrFail($associadoId);

        $dados = $this->validarFormulario($request, $associado->id);

        try {
            DB::transaction(fn () => Pagamento::create($dados + [
                'associado_id' => $associado->id,
                'user_id' => $user->id,
                'associado_nome' => $associado->nome,
                'associado_cpf' => $associado->cpf,
            ]));
        } catch (DomainException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('pagamentos.show', $associadoId)->with('success', 'Pagamento criado com sucesso.');
    }

    public function destroy($pagamentoId)
    {
        $pagamento = Pagamento::findOrFail($pagamentoId);
        $associadoId = $pagamento->associado_id;

        // A receita do financeiro é removida junto (Pagamento::booted)
        try {
            DB::transaction(fn () => $pagamento->delete());
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('pagamentos.show', $associadoId)->with('success', 'Pagamento excluído com sucesso.');
    }

    public function index()
    {
        $search = request('search');

        $pagamentos = Pagamento::with(['associado'])
            ->when($search, function ($query, $search) {
                $query->whereHas('associado', function ($q) use ($search) {
                    $q->where('nome', 'like', "%{$search}%")
                        ->orWhere('cpf', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('mes_referencia')
            ->orderByDesc('id')
            ->paginate(10);

        return view('pagamentos.index', compact('pagamentos', 'search'));
    }

    /**
     * Valida o formulário de pagamento manual e devolve os dados prontos para salvar.
     * O valor aceita o formato brasileiro ("1.234,56") usado pela máscara do campo.
     */
    private function validarFormulario(Request $request, int $associadoId, ?int $ignorarPagamentoId = null): array
    {
        $request->validate([
            'valor' => 'required|string',
            'data_pagamento' => 'required|date',
            'mes_referencia' => 'required|string',
            'metodo_pagamento' => 'nullable|string|max:255',
            'tipo' => 'nullable|in:mensalidade,anuidade',
            'status' => 'nullable|in:pendente,pago,atrasado',
            'numero_documento' => 'nullable|string|max:255',
            'origem' => 'nullable|string|max:255',
            'observacao' => 'nullable|string',
        ]);

        $valor = DinheiroHelper::paraDecimal($request->input('valor'));
        $mesReferencia = MesReferenciaHelper::paraData($request->input('mes_referencia'));
        $tipo = $request->input('tipo') ?: 'mensalidade';

        $erros = [];

        if ($valor === null || (float) $valor <= 0) {
            $erros['valor'] = 'Informe um valor válido, por exemplo 120,00.';
        }

        if (!$mesReferencia) {
            $erros['mes_referencia'] = 'Informe um mês de referência válido.';
        } elseif (Pagamento::existeNoMes($associadoId, $tipo, $mesReferencia, $ignorarPagamentoId)) {
            $erros['mes_referencia'] = 'Já existe um pagamento de ' . $tipo . ' para este associado neste mês.';
        }

        if ($erros) {
            throw \Illuminate\Validation\ValidationException::withMessages($erros);
        }

        return [
            'valor' => $valor,
            'data_pagamento' => $request->input('data_pagamento'),
            'mes_referencia' => $mesReferencia,
            'metodo_pagamento' => $request->input('metodo_pagamento'),
            'tipo' => $tipo,
            'status' => $request->input('status') ?: 'pago',
            'numero_documento' => $request->input('numero_documento'),
            'origem' => $request->input('origem') ?: 'manual',
            'observacao' => $request->input('observacao'),
        ];
    }
}
