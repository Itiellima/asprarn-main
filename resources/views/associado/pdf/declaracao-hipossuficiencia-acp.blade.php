@extends('associado.pdf.layout-declaracao-acp')

@section('titulo', 'DECLARAÇÃO DE HIPOSSUFICIÊNCIA ECONÔMICA')

@section('corpo')
    <p>
        @include('associado.pdf.partials.qualificacao-acp')
        DECLARO, para os fins dos arts. 98 e 99 do Código de Processo Civil e sob as penas da lei, que não tenho
        condições de arcar com as custas e despesas do processo de cumprimento individual da sentença proferida na
        Ação Civil Pública nº
        <span class="campo" contenteditable="true" data-placeholder="número da ACP">{{ $acp }}</span>,
        sem prejuízo do meu sustento e do da minha família.
    </p>
    <p>
        Declaro, ainda, que minha remuneração líquida está comprometida com descontos obrigatórios, conforme
        contracheque anexo.
    </p>
@endsection
