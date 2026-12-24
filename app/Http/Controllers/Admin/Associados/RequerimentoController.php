<?php

namespace App\Http\Controllers\Admin\Associados;

use App\Http\Controllers\Controller;
use App\Models\Associado;


class RequerimentoController extends Controller
{
    // Os documentos são páginas HTML impressas pelo navegador (resources/views/associado/pdf)
    public function show($id)
    {
        $associado = Associado::findOrFail($id);

        return view('associado.pdf.requerimento', compact('associado'));
    }

    public function sesc($id)
    {
        $associado = Associado::findOrFail($id);

        return view('associado.pdf.declaracao-sesc', compact('associado'));
    }

    public function unp($id)
    {
        $associado = Associado::findOrFail($id);

        return view('associado.pdf.unp', compact('associado'));
    }

    public function declaracao($id)
    {
        $associado = Associado::findOrFail($id);

        return view('associado.pdf.declaracao-generica', compact('associado'));
    }

    public function desfiliacao($id)
    {
        $associado = Associado::findOrFail($id);

        return view('associado.pdf.desfiliacao', compact('associado'));
    }

    public function termoDeAdesaoAcp($id)
    {
        $associado = Associado::findOrFail($id);

        return view('associado.pdf.termo-de-adesao-acp', compact('associado'));
    }

    public function beneficiariosProcuracao($id)
    {
        $associado = Associado::findOrFail($id);

        return view('associado.pdf.beneficiarios-procuracao', compact('associado'));
    }

    public function declaracaoAssociadoPromocao($id)
    {
        $associado = Associado::findOrFail($id);

        return view('associado.pdf.declaracao-associado-promocao', compact('associado'));
    }

    /** ACP das promoções: número já preenchido nas declarações (pode ser trocado na tela antes de imprimir) */
    private const ACP_PROMOCOES = '0838522-63.2023.8.20.5001';

    /** 08 da pasta da execução individual: justiça gratuita (CPC, arts. 98 e 99) */
    public function declaracaoHipossuficienciaAcp($id)
    {
        $associado = Associado::with('endereco')->findOrFail($id);
        $acp = self::ACP_PROMOCOES;

        return view('associado.pdf.declaracao-hipossuficiencia-acp', compact('associado', 'acp'));
    }

    /** 09 da pasta da execução individual: não há outra execução do mesmo título */
    public function declaracaoInexistenciaDuplicidadeAcp($id)
    {
        $associado = Associado::with('endereco')->findOrFail($id);
        $acp = self::ACP_PROMOCOES;

        return view('associado.pdf.declaracao-inexistencia-duplicidade-acp', compact('associado', 'acp'));
    }
}