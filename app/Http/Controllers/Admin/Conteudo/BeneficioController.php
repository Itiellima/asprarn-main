<?php

namespace App\Http\Controllers\Admin\Conteudo;

use App\Http\Controllers\Controller;
use App\Models\Beneficio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;


class BeneficioController extends Controller
{
    public function index()
    {
        $beneficios = Beneficio::orderBy('ordem', 'asc')->get();

        return view('beneficio.index', compact('beneficios'));
    }

    public function create()
    {
        $beneficio = new Beneficio();

        return view('beneficio.create', compact('beneficio'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'nome' => 'required',
            'descricao' => 'required',
            'arquivos.*' => 'required|file|mimes:jpg,jpeg,png|max:2048',
        ]);

        $arquivos = $request->file('arquivos');

        DB::beginTransaction();
        try {
            $beneficio = Beneficio::create([
                'nome' => $request->nome,
                'descricao' => $request->descricao,
            ]);

            foreach ($arquivos as $arquivo) {
                $path = $arquivo->store('img', 'midia');

                $beneficio->files()->create([
                    'path' => $path,
                    'tipo_documento' => 'imagem',
                    'status' => 'ativo',
                    'observacao' => 'Upload automatico',
                ]);
            }

            DB::commit();

            return redirect('beneficio')->with('success', 'Beneficio criado com sucesso!');
        } catch (\Exception $e) {
            DB::rollBack();

            report($e); // detalhe técnico vai para o log, não para a tela
            return redirect('beneficio')->with('error', 'Erro ao criar benefício. Tente novamente.');
        }
    }


    public function edit(Beneficio $beneficio)
    {
        return view('beneficio.edit', compact('beneficio'));
    }

    public function update(Request $request, $id)
    {
        $beneficio = Beneficio::findOrFail($id);

        $request->validate([
            'nome' => 'required',
            'descricao' => 'required',
            'arquivos.*' => 'image|mimes:jpeg,png,jpg,gif,svg|max:2048',
        ]);

        DB::beginTransaction();
        try {

            $beneficio->update([
                'nome' => $request->nome,
                'descricao' => $request->descricao,
            ]);

            if ($request->hasFile('arquivos')) {
                foreach ($beneficio->files as $file) {
                    if (Storage::disk('midia')->exists($file->path)) {
                        Storage::disk('midia')->delete($file->path);
                    }
                }
                $beneficio->files()->delete();
            }

            if ($request->hasFile('arquivos')) {
                foreach ($request->file('arquivos') as $arquivo) {
                    $path = $arquivo->store('img', 'midia');

                    $beneficio->files()->create([
                        'path' => $path,
                        'tipo_documento' => 'imagem',
                        'status' => 'ativo',
                        'observacao' => 'Upload automatico',
                    ]);
                }
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            report($e); // detalhe técnico vai para o log, não para a tela
            return redirect('beneficio')->with('error', 'Erro ao atualizar benefício. Tente novamente.');
        }

        return redirect()->route('beneficio.index')->with('success', 'Beneficio atualizado com sucesso!');
    }

    public function destroy($id)
    {
        $beneficio = Beneficio::findOrFail($id);
        
        DB::beginTransaction();
        try {

            foreach ($beneficio->files as $file) {
                Storage::disk('midia')->delete($file->path);
            }

            $beneficio->files()->delete();

            $beneficio->delete($id);

            DB::commit();
            return redirect('beneficio')->with('success', 'Beneficio excluido com sucesso!');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect('beneficio')->with('error', 'Erro ao excluir beneficio!');
        }
    }

    public function order()
    {
        $beneficios = Beneficio::orderBy('ordem', 'asc')->get();

        return view('beneficio.order', compact('beneficios'));
    }

    public function ordenar(Request $request)
    {
        $request->validate([
            'ordem'   => ['required', 'array'],
            'ordem.*' => ['integer', 'exists:beneficios,id'],
        ]);

        foreach ($request->ordem as $index => $id) {
            Beneficio::where('id', $id)->update([
                'ordem' => $index + 1
            ]);
        }

        return redirect()->back()->with('success', 'Ordem atualizada com sucesso.');
    }
}
