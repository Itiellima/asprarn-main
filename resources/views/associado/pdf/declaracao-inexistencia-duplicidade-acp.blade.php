@extends('associado.pdf.layout-declaracao-acp')

@section('titulo', 'DECLARAÇÃO DE INEXISTÊNCIA DE DUPLICIDADE DE EXECUÇÃO')

@section('corpo')
    <p>
        @include('associado.pdf.partials.qualificacao-acp')
        DECLARO, para os devidos fins e sob as penas da lei, que NÃO EXISTE DUPLICIDADE DE EXECUÇÃO do título judicial
        coletivo decorrente da sentença proferida na Ação Civil Pública nº
        <span class="campo" contenteditable="true" data-placeholder="número da ACP">{{ $acp }}</span>.
    </p>
    <p>
        Declaro que optei por promover a execução individual do referido título exclusivamente por meio do presente
        cumprimento de sentença.
    </p>
    <p>
        Declaro, ainda, que não requeri a execução do referido título nos autos da ação coletiva, nem ajuizei ou
        promovi outra execução individual do mesmo título em qualquer outra unidade judicial, e que não promovi a
        execução do mesmo direito por meio de cumprimento de sentença proposto pela Associação dos Praças da Polícia
        Militar do Estado do Rio Grande do Norte – ASPRA PM/RN.
    </p>
    <p>
        Por ser expressão da verdade, firmo a presente declaração.
    </p>
@endsection
