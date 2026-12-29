<?php

namespace App\Http\Controllers\Whatsapp;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Whatsapp\Canal;
use App\Models\Whatsapp\Configuracao;
use App\Models\Whatsapp\Fila;
use App\Services\Whatsapp\ArquivoAtendimento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Números de WhatsApp, setores, atendentes e menu do robô (presidentes e admin) */
class ConfiguracaoController extends Controller
{
    public function index(ArquivoAtendimento $arquivos)
    {
        return view('whatsapp.config', [
            'canais' => Canal::with('filas')->orderBy('nome')->get(),
            'filas' => Fila::with('atendentes:id,name')->orderBy('nome')->get(),
            'equipe' => User::whereHas('roles', fn ($q) => $q->whereIn('name', ['presidente', 'presidente_deliberativo', 'admin', 'moderador', 'financeiro', 'advogado', 'estagiario', 'secretaria_juridica']))
                ->orderBy('name')->get(['id', 'name']),
            'arquivosDias' => Configuracao::atual()->arquivos_dias,
            'uso' => $arquivos->uso(),
        ]);
    }

    /** Prazo de guarda das fotos, documentos e áudios (vazio = não apaga) */
    public function arquivos(Request $request)
    {
        $d = $request->validate(['arquivos_dias' => ['nullable', 'integer', 'between:7,3650']], ['arquivos_dias.between' => 'O prazo vai de 7 a 3650 dias (ou deixe em branco para não apagar).']);
        Configuracao::atual()->update(['arquivos_dias' => $d['arquivos_dias'] ?? null]);

        return back()->with('success', 'Prazo dos arquivos salvo.');
    }

    public function canal(Request $request, ?Canal $canal = null)
    {
        $d = $request->validate([
            'nome' => ['required', 'string', 'max:60'],
            'numero' => ['nullable', 'string', 'max:20'],
            'instancia' => ['required', 'string', 'max:60', Rule::unique('wpp_canais', 'instancia')->ignore($canal?->id)],
            'boas_vindas' => ['nullable', 'string', 'max:2000'],
            'fora_do_horario' => ['nullable', 'string', 'max:2000'],
            'hora_inicio' => ['nullable', 'date_format:H:i'],
            'hora_fim' => ['nullable', 'date_format:H:i'],
            'dias' => ['nullable', 'array'],
            'dias.*' => ['integer', 'between:1,7'],
            'filas' => ['nullable', 'array'],
            'filas.*' => ['nullable', 'integer', 'between:1,99'],
        ], ['instancia.unique' => 'Já existe um número com esta instância.']);

        DB::transaction(function () use ($request, $d, &$canal) {
            $dados = collect($d)->except(['dias', 'filas'])->all() + [
                'dias' => implode(',', $d['dias'] ?? [1, 2, 3, 4, 5, 6, 7]),
                'padrao' => $request->boolean('padrao'),
                'ativo' => $request->boolean('ativo', true),
            ];
            if ($dados['padrao']) {
                Canal::where('padrao', true)->update(['padrao' => false]); // só um número para os avisos automáticos
            }
            $canal = $canal ? tap($canal)->update($dados) : Canal::create($dados);

            // Menu: setor => número da opção (em branco = fora do menu deste número)
            $menu = collect($d['filas'] ?? [])->filter(fn ($o) => $o !== null && $o !== '')->map(fn ($o) => ['opcao' => (int) $o]);
            $canal->filas()->sync($menu->all());
        });

        return back()->with('success', "Número {$canal->nome} salvo.");
    }

    public function fila(Request $request, ?Fila $fila = null)
    {
        $d = $request->validate([
            'nome' => ['required', 'string', 'max:80'],
            'descricao' => ['nullable', 'string', 'max:255'],
            'atendentes' => ['nullable', 'array'],
            'atendentes.*' => ['integer', 'exists:users,id'],
        ]);
        $dados = ['nome' => $d['nome'], 'descricao' => $d['descricao'] ?? null, 'ativa' => $request->boolean('ativa', true)];
        $fila = $fila ? tap($fila)->update($dados) : Fila::create($dados);
        $fila->atendentes()->sync($d['atendentes'] ?? []);

        return back()->with('success', "Setor {$fila->nome} salvo.");
    }
}
