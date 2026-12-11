<?php

namespace App\Http\Controllers\Publico;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class PerguntasFrequentesController extends Controller
{
    public function index()
    {
        return view('perguntas_frequentes.index');
    }
}
