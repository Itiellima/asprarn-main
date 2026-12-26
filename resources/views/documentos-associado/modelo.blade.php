{{-- Documento criado pela ASPRA em Cadastros do sistema: o texto do modelo já vem com os dados do associado --}}
@extends('associado.pdf.layout')

@section('titulo', $tipo->nome)

@section('conteudo')
    <div class="conteudo documento-modelo" style="margin-top: 1.5cm; text-align: justify">
        {!! $html !!}
    </div>

    <div class="assinatura">
        <img src="/img/assinatura-pr.png" alt="Assinatura">
    </div>

    <style>
        .documento-modelo p { text-indent: 1.5cm; margin: 0 0 .6rem; }
        .documento-modelo h3 { text-align: center; font-size: 14pt; font-weight: bold; margin: 0 0 1.2rem; }
        .documento-modelo table { width: 100%; border-collapse: collapse; }
        .documento-modelo td, .documento-modelo th { border: 1px solid #000; padding: 4px; }
    </style>
@endsection
