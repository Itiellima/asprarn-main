@extends('associado.pdf.layout')

@section('titulo', $doc->especieDescricao() . ' ' . $doc->numeroDocumento())

@section('conteudo')
    <style>
        .barra-acoes .btn-secondary { display: none; }
        .texto-doc { white-space: pre-wrap; text-align: justify; font-size: 11.5pt; line-height: 1.5; }
        .texto-doc.formatado { white-space: normal; font-family: 'Times New Roman', Times, serif; font-size: 12pt; line-height: 1.5; }
        .texto-doc.formatado p { margin: 0 0 6pt; text-indent: 1.5cm; }
        .texto-doc.formatado table { border-collapse: collapse; width: 100%; }
        .texto-doc.formatado td, .texto-doc.formatado th { border: 1px solid #555; padding: 3pt 5pt; }
        .texto-doc.formatado blockquote { margin-left: 4cm; font-size: 10.5pt; }
        .assin { font-size: 9.5pt; border-top: 1px solid #999; margin-top: 1.5rem; padding-top: .5rem; }
        .assin p { margin: 0 0 .35rem; }
    </style>

    <div class="titulo-documento">{{ mb_strtoupper($doc->especieDescricao()) }} – {{ $doc->titulo }}</div>

    <div class="conteudo compacto">
        <p style="font-size: 10pt">Processo nº <strong>{{ $doc->processo->numero }}</strong> · Documento nº <strong>{{ $doc->numeroDocumento() }}</strong>
            @if ($doc->cancelado()) · <strong style="color:#b00">CANCELADO</strong> ({{ $doc->cancelado_motivo }}) @endif</p>

        <div class="texto-doc{{ $doc->formato === 'html' ? ' formatado' : '' }}">{!! $doc->formato === 'html' ? $doc->conteudoHtml() : e($doc->conteudo) !!}</div>

        <div class="assin">
            @forelse ($doc->assinaturas as $a)
                <p>Documento assinado eletronicamente por <strong>{{ $a->nome }}</strong>@if ($a->cargo), {{ $a->cargo }}@endif,
                    em {{ $a->assinado_em->format('d/m/Y') }}, às {{ $a->assinado_em->format('H:i') }}.
                    Código de verificação: <strong>{{ $a->codigo }}</strong>.</p>
            @empty
                <p><em>Rascunho – ainda não assinado.</em></p>
            @endforelse
            @if ($doc->assinaturas->isNotEmpty())
                <p>A autenticidade pode ser conferida em {{ url('/verificar-documento') }}/<em>código</em>.</p>
            @endif
        </div>
    </div>
@endsection
