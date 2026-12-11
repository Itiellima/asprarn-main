<?php

namespace App\Http\Controllers\Admin\Gestao;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Situacao;
use App\Models\Opm;
use App\Models\AcaoJudicial;

class ConfiguracoesController extends Controller
{
    
    public function index()
    {
        $situacoes = Situacao::all();

        $acoes = AcaoJudicial::all();

        $opms = Opm::orderBy('nome', 'asc')->get();

        return view('configuracoes.index', compact('situacoes', 'opms', 'acoes'));
    }
}
