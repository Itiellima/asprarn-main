{{-- Documento do Protocolo para imprimir ou salvar em PDF, no timbre do setor que o produziu --}}
@php $t = ($doc->unidade ?? new \App\Models\ProtocoloUnidade())->timbre($doc->timbre_departamento); @endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>{{ $doc->especieDescricao() }} {{ $doc->numeroDocumento() }} - ASPRA</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">
    @include('protocolo.partials.timbre-estilo')
    <style>
        body { background: #e9ecef; }
        .pagina { width: 21cm; min-height: 29.7cm; padding: 1.3cm 2cm 1.5cm 2cm; margin: 1cm auto; border: 1px solid #ccc; background: #fff;
            font-family: 'Times New Roman', Times, serif; font-size: 12pt; box-sizing: border-box; display: flex; flex-direction: column; overflow: hidden; }
        .barra-acoes { position: sticky; top: 0; z-index: 10; text-align: center; padding: .5rem; background: #e9ecef; }
        .titulo-documento { text-align: center; text-decoration: underline; font-weight: bold; margin-bottom: .8rem; }
        .texto-doc { white-space: pre-wrap; text-align: justify; font-size: 11.5pt; line-height: 1.5; }
        .texto-doc.formatado { white-space: normal; font-size: 12pt; line-height: 1.5; }
        .texto-doc.formatado p { margin: 0 0 6pt; text-indent: 1.5cm; }
        .texto-doc.formatado table { border-collapse: collapse; width: 100%; }
        .texto-doc.formatado td, .texto-doc.formatado th { border: 1px solid #555; padding: 3pt 5pt; }
        .texto-doc.formatado blockquote { margin-left: 4cm; font-size: 10.5pt; }
        .assin { font-size: 9.5pt; border-top: 1px solid #999; margin-top: 1.5rem; padding-top: .5rem; margin-bottom: .6cm; }
        .assin p { margin: 0 0 .35rem; }
        .folha { width: 100%; border-collapse: collapse; }
        .folha > * > tr > td { padding: 0; }
        @page { size: A4; margin: 0; }
        @media print {
            body { background: #fff; }
            .barra-acoes { display: none; }
            /* O timbre e o rodapé se repetem em todas as páginas, com espaço reservado para o texto não passar por cima */
            .pagina { display: block; margin: 0; border: 0; width: 21cm; min-height: 0; padding-top: 0; padding-bottom: 0; overflow: visible; }
            .timbre-cab { margin-top: 0; }
            .timbre-rod { position: fixed; left: 0; right: 0; bottom: 0; margin: 0; }
            .espaco-rodape { height: 3cm; }
            .texto-doc p { orphans: 2; widows: 2; }
            .assin { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="barra-acoes"><button type="button" class="btn btn-primary btn-sm" onclick="window.print()">Imprimir / salvar em PDF</button></div>
    <div class="pagina" id="documento">
        <table class="folha" role="presentation">
        <thead><tr><td>@include('protocolo.partials.timbre-cabecalho')</td></tr></thead>
        <tfoot><tr><td><div class="espaco-rodape"></div></td></tr></tfoot>
        <tbody><tr><td>
        <div class="titulo-documento">{{ mb_strtoupper($doc->especieDescricao()) }} – {{ $doc->titulo }}</div>
        <p style="font-size: 10pt; margin-bottom: .6rem">Processo nº <strong>{{ $doc->processo->numero }}</strong> · Documento nº <strong>{{ $doc->numeroDocumento() }}</strong>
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

        </td></tr></tbody>
        </table>

        @include('protocolo.partials.timbre-rodape')
    </div>
</body>
</html>
