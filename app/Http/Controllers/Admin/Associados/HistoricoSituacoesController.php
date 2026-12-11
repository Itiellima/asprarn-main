<?php

namespace App\Http\Controllers\Admin\Associados;

use App\Http\Controllers\Controller;
use App\Models\Associado;
use App\Models\HistoricoSituacoes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HistoricoSituacoesController extends Controller
{
    public function storeHistorico(Request $request, $id) {

        if($request){
            $request->validate([
                'situacao' => 'required|string|max:50',
                'observacao' => 'nullable|string|max:200',
                'data_inicio' => 'required|date',
                'data_fim' => 'nullable|date',

            ]);
        }else{
            return redirect()->back()->with('error', 'Erro ao inserir um historico')->withInput();
        }

        $associado = Associado::findOrFail($id);

        DB::beginTransaction();
        try {

            $associado->historicoSituacoes()->create([
                'situacao' => $request->situacao,
                'observacao' => $request->observacao,
                'data_inicio' => $request->data_inicio,
                'data_fim' => $request->data_fim,
            ]);
    
            DB::commit();
            return redirect()->back()->with('success', 'Historico criado com sucesso!');

        } catch (\Exception $e){
            DB::rollBack();
            report($e); // detalhe técnico vai para o log, não para a tela
            return redirect()->back()->with('error', 'Erro ao inserir o histórico. Tente novamente.');

        }
        
    }


    public function destroyHistorico($associadoId, $historicoId){

        $historico = HistoricoSituacoes::where('associado_id', $associadoId)
            ->where('id', $historicoId)
            ->firstOrFail();

        $historico->delete();

        return redirect()->back()->with('success', 'Historico excluido com sucesso!');
    }

    public function update(Request $request, $associadoId, $historicoId){

        if($request){
            $request->validate([
                'situacao' => 'required|string|max:50',
                'observacao' => 'nullable|string|max:200',
                'data_inicio' => 'required|date',
                'data_fim' => 'nullable|date',

            ]);
        }else{
            return redirect()->back()->with('error', 'Erro ao atualizar o historico')->withInput();
        }

        $historico = HistoricoSituacoes::where('associado_id', $associadoId)
            ->where('id', $historicoId)
            ->firstOrFail();

        DB::beginTransaction();
        try {

            $historico->update([
                'situacao' => $request->situacao,
                'observacao' => $request->observacao,
                'data_inicio' => $request->data_inicio,
                'data_fim' => $request->data_fim,
            ]);
    
            DB::commit();
            return redirect()->back()->with('success', 'Historico atualizado com sucesso!');

        } catch (\Exception $e){
            DB::rollBack();
            report($e); // detalhe técnico vai para o log, não para a tela
            return redirect()->back()->with('error', 'Erro ao atualizar o histórico. Tente novamente.');

        }
    }

}
